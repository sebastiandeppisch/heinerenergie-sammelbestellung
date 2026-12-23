<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Enums\GroupRole;
use App\Models\Advice;
use App\Models\User;
use App\Services\AdviceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Override;
use Tests\TestCase;

class AdviceServiceTest extends TestCase
{
    use RefreshDatabase;

    private AdviceService $adviceService;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->adviceService = app(AdviceService::class);
    }

    public function test_get_distance_returns_null_for_null_user(): void
    {
        $advice = Advice::factory()->create();

        $distance = $this->adviceService->getDistance($advice, null);

        $this->assertNull($distance);
    }

    public function test_can_edit_returns_correct_permission(): void
    {
        $advisor = User::factory()->withRole(GroupRole::ADVISOR)->create();
        $unrelatedUser = User::factory()->withRole(GroupRole::ADVISOR)->create();
        $advice = Advice::factory()->create(['advisor_id' => $advisor->id]);

        $this->assertTrue($this->adviceService->canEdit($advice, $advisor));
        $this->assertFalse($this->adviceService->canEdit($advice, $unrelatedUser));
    }
}
