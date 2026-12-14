<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Valid answers to the required Day Visit questions (App\Support\DayVisitProfile). */
    protected function dayVisitProfile(array $overrides = []): array
    {
        return ['visit_profile' => array_merge([
            'country' => 'Malaysia',
            'state_region' => 'Sabah',
            'age_group' => '31_45',
            'visitor_type' => 'first_time',
            'residency' => 'local',
            'heard_from' => 'website',
            'primary_purpose' => 'See wildlife with the family',
        ], $overrides)];
    }
}
