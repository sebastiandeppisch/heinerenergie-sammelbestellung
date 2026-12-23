<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\FormDefinitionToMapPointStatus;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Points of submissions with this option chosen get the status.
 */
#[TypeScript]
class FormToMapPointStatusData extends Data
{
    public function __construct(
        public string $option_value,
        public string $status_id,
    ) {}

    public static function fromModel(FormDefinitionToMapPointStatus $model): self
    {
        return new self(
            option_value: $model->option_value,
            status_id: $model->status->uuid,
        );
    }
}
