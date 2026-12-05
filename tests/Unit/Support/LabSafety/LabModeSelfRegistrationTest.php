<?php

declare(strict_types=1);

namespace Tests\Unit\Support\LabSafety;

use App\Support\LabSafety\LabMode;
use Tests\TestCase;

final class LabModeSelfRegistrationTest extends TestCase
{
    protected function tearDown(): void
    {
        LabMode::override(null);
        parent::tearDown();
    }

    public function test_registration_is_unchanged_outside_lab_mode(): void
    {
        LabMode::override(false);
        config(['seo-ops-lab.self_registration' => false]);

        $this->assertTrue(LabMode::allowsSelfRegistration());
    }

    public function test_registration_is_off_in_lab_mode_by_default(): void
    {
        LabMode::override(true);
        config(['seo-ops-lab.self_registration' => false]);

        $this->assertFalse(LabMode::allowsSelfRegistration());
    }

    public function test_lab_mode_can_opt_back_in_explicitly(): void
    {
        LabMode::override(true);
        config(['seo-ops-lab.self_registration' => true]);

        $this->assertTrue(LabMode::allowsSelfRegistration());
    }
}
