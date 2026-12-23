<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\GroupRole;
use App\Models\FormDefinition;
use App\Models\FormSubmission;
use App\Models\User;
use App\Policies\Concerns\GroupContextHelper;
use Illuminate\Auth\Access\HandlesAuthorization;

class FormSubmissionPolicy
{
    use GroupContextHelper;
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('viewAny', FormDefinition::class);
    }

    /**
     * The roles its form needs in the submission's group are needed for the submission as well. Advisors who may see the protected data of the
     * advice created from it see the submission as well.
     */
    public function view(User $user, FormSubmission $formSubmission): bool
    {
        $requiredRoles = $formSubmission->formDefinition?->requiredRoles() ?? [GroupRole::ADMIN];

        if ($formSubmission->group !== null && $user->can('saveInGroup', [FormDefinition::class, $formSubmission->group, $requiredRoles])) {
            return true;
        }

        return $formSubmission->advice !== null && $user->can('viewDataProtected', $formSubmission->advice);
    }
}
