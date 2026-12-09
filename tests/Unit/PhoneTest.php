<?php

namespace Tests\Unit;

use App\Support\Phone;
use Tests\TestCase;

class PhoneTest extends TestCase
{
    public function test_normalizes_nigerian_local_number_to_e164(): void
    {
        $this->assertSame('+2348061559532', Phone::normalize('08061559532'));
        $this->assertSame('+2348061559532', Phone::normalize('0806 155 9532'));
        $this->assertSame('+2348061559532', Phone::normalize('080-6155-9532'));
    }

    public function test_keeps_international_formats(): void
    {
        $this->assertSame('+2348061559532', Phone::normalize('+2348061559532'));
        $this->assertSame('+2348061559532', Phone::normalize('2348061559532'));
        $this->assertSame('+2348061559532', Phone::normalize('002348061559532'));
        $this->assertSame('+14155552671', Phone::normalize('+1 415 555 2671'));
    }

    public function test_rejects_invalid_numbers(): void
    {
        $this->assertNull(Phone::normalize(null));
        $this->assertNull(Phone::normalize(''));
        $this->assertNull(Phone::normalize('123'));
        $this->assertNull(Phone::normalize('not-a-number'));
        $this->assertSame('2348061559532', Phone::digits('08061559532'));
    }
}
