<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Storage;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Tes tidak boleh menulis ke storage asli: foto absen tes bernama {id}-in.jpg
        // akan menimpa foto absen sungguhan dengan id yang sama.
        Storage::fake('local');
    }
}
