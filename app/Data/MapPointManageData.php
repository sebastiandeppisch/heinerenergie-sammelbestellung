<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\PublicConsent;
use App\Models\FormSubmission;
use App\Models\MapPoint;
use App\Models\MapPointStatus;
use App\Services\MapPointConsentService;
use App\Services\MapPointFollowUpService;
use Illuminate\Support\Carbon;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The point as its person sees it on the manage page.
 */
#[TypeScript]
class MapPointManageData extends Data
{
    /**
     * @param  array<int, string>  $characteristics
     * @param  array<int, string>  $consented_labels
     * @param  array<int, MapPointStatusData>  $statuses  the statuses the person can choose from
     * @param  array<int, string>  $offered_labels  the details the second level would show now
     */
    public function __construct(
        public string $title,
        public string $description,
        public ?string $location,
        public ?string $category,
        public array $characteristics,
        public bool $published,
        public PublicConsent $public_consent,
        public string $public_consent_label,
        public ?Carbon $public_consent_at,
        public bool $shows_details,
        public array $consented_labels,
        public string $point_text,
        public string $details_text,
        public array $offered_labels,
        public bool $has_contact_email,
        public bool $contact_enabled,
        public bool $contact_email_confirmed,
        /** The submission also asked for an advice, deleting the point keeps it. */
        public bool $has_advice,
        /** The button to the follow-up form, null when the form that created the point has none. */
        public ?string $follow_up_button_text = null,
        public ?string $status_id = null,
        public array $statuses = [],
    ) {}

    public static function fromModel(MapPoint $model): self
    {
        $model->loadMissing(['category', 'status', 'characteristics']);
        $consents = app(MapPointConsentService::class);
        $preview = $consents->previewForPoint($model);
        $fields = $model->public_consent_fields ?? [];

        return new self(
            title: $model->title,
            description: $model->description ?? '',
            location: $model->location,
            category: $model->category?->name,
            characteristics: $model->characteristics->pluck('name')->all(),
            published: $model->published,
            public_consent: $model->public_consent,
            public_consent_label: $model->public_consent->label(),
            public_consent_at: $model->public_consent_at,
            shows_details: $model->public_consent === PublicConsent::GIVEN && array_diff($fields, [MapPointConsentService::COORDINATE]) !== [],
            consented_labels: $model->public_consent === PublicConsent::GIVEN ? $consents->labelsOf($fields) : [],
            point_text: $preview['point_text'],
            details_text: $preview['details_text'],
            offered_labels: $preview['labels'],
            has_contact_email: $model->contact_email !== null,
            contact_enabled: $model->contact_enabled,
            contact_email_confirmed: $model->contact_email_verified_at !== null,
            has_advice: $model->pointable instanceof FormSubmission && $model->pointable->advice_id !== null,
            follow_up_button_text: app(MapPointFollowUpService::class)->buttonTextFor($model),
            status_id: $model->status?->uuid,
            statuses: MapPointStatus::selectableFor($model->category_id)->with('category')->get()->map(MapPointStatusData::fromModel(...))->all(),
        );
    }
}
