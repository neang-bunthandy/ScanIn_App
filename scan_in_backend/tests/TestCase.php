<?php
// Automated test suite: TestCase.php.

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (\Illuminate\Support\Facades\DB::transactionLevel() > 0) {
            \App\Models\CampusSetting::query()->update([
                'enforce_gps' => false,
                'allow_face_id_checkin' => true,
            ]);
        }
    }
}
