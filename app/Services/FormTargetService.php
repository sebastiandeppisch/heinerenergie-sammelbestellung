<?php

declare(strict_types=1);

namespace App\Services;

use App\Data\AdviceTargetPayload;
use App\Data\ConsentChoiceData;
use App\Data\FormTargetNoticeData;
use App\Data\FormTargetPayload;
use App\Data\MapPointTargetPayload;
use App\Enums\FieldType;
use App\Enums\PublicConsent;
use App\Events\Advice\AdviceCreatedByFormSubmission;
use App\Events\MapPointCreatedByFormSubmission;
use App\Jobs\SendNewAdviceInfoToAdvisors;
use App\Mail\AdviceCreated;
use App\Models\Advice;
use App\Models\FormDefinitionToMapPoint;
use App\Models\FormField;
use App\Models\FormSubmission;
use App\Models\MapPoint;
use App\Models\MapPointCategory;
use App\Models\MapPointCharacteristic;
use App\Models\User;
use App\Notifications\SystemErrorNotification;
use App\ValueObjects\StoredImage;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Runs the targets of a form (advice, map point). What they create is read from the form when the submission is
 * stored, so a submission waiting for its confirmation is not affected by later changes to the form.
 */
class FormTargetService
{
    public function __construct(
        private readonly MapPointFieldService $mapPointFields,
        private readonly MapPointEditLinkService $editLinks,
        private readonly MapPointFollowUpService $followUps,
    ) {}

    /**
     * @param  ConsentChoiceData  $consentChoice  what the submitter chose in the consent block of a map point target
     */
    public function prepare(FormSubmission $submission, ConsentChoiceData $consentChoice = new ConsentChoiceData): FormTargetPayload
    {
        $formDefinition = $submission->formDefinition;
        $mapPointCreator = $formDefinition->mapPointCreator;

        return new FormTargetPayload(
            advice: $formDefinition->adviceCreator?->prepare($submission),
            // Follow-up forms write into an existing point when they are submitted, see MapPointFollowUpService.
            map_point: $mapPointCreator === null || $mapPointCreator->isUpdate() ? null : $mapPointCreator->prepare($submission, $consentChoice),
        );
    }

    /**
     * Like prepare, but a failure leaves the payload empty, so the targets are prepared again when they run.
     * The choice in the consent block is lost then, so the point is not shown until the submitter consents.
     */
    public function prepareOrNull(FormSubmission $submission, ConsentChoiceData $consentChoice = new ConsentChoiceData): ?FormTargetPayload
    {
        try {
            return DB::transaction(fn (): FormTargetPayload => $this->prepare($submission, $consentChoice));
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * Creates all targets or none. A failure keeps the submission, marks it and notifies the system admins.
     *
     * @param  ConsentChoiceData  $consentChoice  only used when there is no payload yet
     * @return Collection<int, FormTargetNoticeData>
     */
    public function run(FormSubmission $submission, ?FormTargetPayload $payload, ConsentChoiceData $consentChoice = new ConsentChoiceData): Collection
    {
        try {
            return DB::transaction(fn (): Collection => $this->execute($submission, $payload ?? $this->prepare($submission, $consentChoice)));
        } catch (Throwable $e) {
            report($e);
            $submission->refresh()->update(['targets_failed_at' => now(), 'targets_error' => $e->getMessage()]);
            $this->notifyAdmins($submission, $e);

            return new Collection;
        }
    }

    /**
     * @return Collection<int, FormTargetNoticeData>
     */
    public function execute(FormSubmission $submission, FormTargetPayload $payload): Collection
    {
        $notices = new Collection;

        if ($payload->advice !== null) {
            $this->createAdvice($submission, $payload->advice);
        }

        if ($payload->map_point !== null) {
            $creator = $submission->formDefinition?->mapPointCreator;
            $followUpForm = $creator?->followUpFormDefinition;
            $followUp = $creator !== null && $followUpForm !== null && $this->followUps->stillFits($creator, $followUpForm) ? $creator : null;
            [$mapPoint, $token] = $this->createMapPoint($submission, $payload->map_point, issueToken: $payload->map_point->contact_email !== null || $followUp !== null);
            $notice = $this->mapPointNotice($mapPoint, $token, $followUp);

            if ($notice !== null) {
                $notices->push($notice);
            }
        }

        return $notices;
    }

    /**
     * The mail and the follow-up button carry the same token, a second one would make the link in the mail invalid.
     */
    private function mapPointNotice(MapPoint $mapPoint, ?string $token, ?FormDefinitionToMapPoint $followUp): ?FormTargetNoticeData
    {
        if ($token === null) {
            return null;
        }

        $byMail = $mapPoint->contact_email !== null;
        $text = match (true) {
            $byMail && $followUp !== null => 'Den Link zum Verwalten haben wir dir per E-Mail geschickt. Möchtest du noch mehr erzählen, z. B. mit Fotos?',
            $byMail => 'Den Link zum Verwalten haben wir dir per E-Mail geschickt.',
            default => 'Möchtest du noch mehr erzählen, z. B. mit Fotos? Der Link gilt nur hier und für '.config('forms.map_point_edit.expires_days').' Tage.',
        };

        return new FormTargetNoticeData(
            title: 'Dein Eintrag ist angelegt.',
            text: $text,
            url: $followUp === null ? null : $this->editLinks->followUpUrl($token),
            url_label: $followUp?->follow_up_button_text,
        );
    }

    private function createAdvice(FormSubmission $submission, AdviceTargetPayload $payload): Advice
    {
        $advice = DB::transaction(function () use ($submission, $payload): Advice {
            $advice = Advice::create([
                'address' => $payload->address,
                'email' => $payload->email,
                'phone' => $payload->phone,
                'first_name' => $payload->first_name,
                'last_name' => $payload->last_name,
                'group_id' => $payload->group_id,
                'type' => $payload->type,
            ]);

            event(new AdviceCreatedByFormSubmission($advice, $submission));

            $submission->update(['advice_id' => $advice->id]);

            return $advice->fresh() ?? $advice;
        });

        Log::info('Created advice from form submission', [
            'advice_id' => $advice->id,
            'form_submission_id' => $submission->id,
        ]);

        // A later target may still fail and roll the advice back, so nothing leaves before the commit.
        SendNewAdviceInfoToAdvisors::dispatch($advice)->afterCommit();
        Mail::to($advice->email)->send(new AdviceCreated($advice)->afterCommit());

        return $advice;
    }

    /**
     * @return array{0: MapPoint, 1: string|null} the point and the token of its manage link
     */
    private function createMapPoint(FormSubmission $submission, MapPointTargetPayload $payload, bool $issueToken): array
    {
        return DB::transaction(function () use ($submission, $payload, $issueToken): array {
            $mapPoint = MapPoint::create([
                'group_id' => $payload->group_id,
                'title' => $payload->title,
                'description' => $payload->description,
                'coordinate' => $payload->coordinate,
                'published' => false,
                'category_id' => $payload->category_id === null ? null : MapPointCategory::findOrFail($payload->category_id)->id,
                'map_point_status_id' => $payload->status_id,
                'location' => $payload->location,
                'contact_email' => $payload->contact_email,
                'contact_enabled' => $payload->contact_enabled,
                'public_consent' => $payload->public_consent,
                'public_consent_at' => $payload->public_consent === PublicConsent::NOT_REQUIRED ? null : $submission->submitted_at,
                'public_consent_text' => $payload->public_consent_text,
                'public_consent_fields' => $payload->public_consent_fields,
            ]);

            // Characteristics deleted or moved away since the submission are left out.
            $characteristicIds = MapPointCharacteristic::whereIn('id', $payload->characteristic_ids)->get()
                ->filter(fn (MapPointCharacteristic $characteristic): bool => $characteristic->isSelectableFor($mapPoint->category_id))
                ->modelKeys();
            $mapPoint->characteristics()->sync($characteristicIds);

            // Fields of characteristics that were not chosen are not among these fields, so their values are skipped.
            $fields = $this->mapPointFields->effectiveFields($mapPoint->category_id, $characteristicIds);
            // A value that does not fit its field is left out, the point is created anyway.
            $this->mapPointFields->syncValues($mapPoint, $this->mapPointFields->validValues($fields, $this->withStoredImages($fields, $payload->field_values)), $fields);

            // @phpstan-ignore argument.type (Pointable<FormSubmission> satisfies Pointable<Model> at runtime; PHPStan invariance limitation)
            $mapPoint->pointable()->associate($submission);
            $mapPoint->save();

            $token = $issueToken ? $this->editLinks->issue($mapPoint) : null;

            event(new MapPointCreatedByFormSubmission($mapPoint, $submission, $token));

            return [$mapPoint->fresh() ?? $mapPoint, $token];
        });
    }

    /**
     * Images of the submission are copied onto the point, so both can be deleted on their own.
     *
     * @param  EloquentCollection<int, FormField>  $fields
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function withStoredImages(EloquentCollection $fields, array $values): array
    {
        foreach ($fields->where('type', FieldType::IMAGE) as $field) {
            if (array_key_exists($field->uuid, $values)) {
                $values[$field->uuid] = array_map(fn (string $path): StoredImage => new StoredImage($path), (array) $values[$field->uuid]);
            }
        }

        return $values;
    }

    private function notifyAdmins(FormSubmission $submission, Throwable $e): void
    {
        $notification = new SystemErrorNotification(
            'Ziele einer Formular-Einsendung fehlgeschlagen',
            $e->getMessage(),
            formSubmission: $submission,
        );

        User::where('is_admin', true)->get()->each->notify($notification);
    }
}
