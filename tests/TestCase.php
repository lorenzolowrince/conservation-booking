<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Valid answers to the required Day Visit questions (App\Support\DayVisitProfile). */
    protected function dayVisitProfile(array $overrides = []): array
    {
        return ['visit_profile' => array_merge([
            'country' => 'MY',
            'state_region' => 'Sabah',
            'age_group' => '31_45',
            'visitor_type' => 'first_time',
            'heard_from' => 'website',
            'visit_purpose' => 'family_experience',
        ], $overrides)];
    }
}
