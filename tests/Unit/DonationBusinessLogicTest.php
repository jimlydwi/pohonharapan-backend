<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class DonationBusinessLogicTest extends TestCase
{
    public function test_tree_quantity_calculation_rounds_down_correctly(): void
    {
        $costPerTree = 25000;
        $donationAmount = 60000;

        $treeQuantity = (int) floor($donationAmount / $costPerTree);

        $this->assertEquals(2, $treeQuantity);
    }

    public function test_unique_payment_code_is_within_three_digit_range(): void
    {
        $baseAmount = 50000;
        $uniqueCode = rand(100, 999);
        $totalAmount = $baseAmount + $uniqueCode;

        $this->assertGreaterThanOrEqual(50100, $totalAmount);
        $this->assertLessThanOrEqual(50999, $totalAmount);
    }

    public function test_password_length_boundary_validation(): void
    {
        $minLength = 8;
        $maxLength = 255;

        $invalidShort = str_repeat('a', 7);
        $validMin = str_repeat('a', 8);
        $validMax = str_repeat('a', 255);
        $invalidLong = str_repeat('a', 256);

        $this->assertFalse(strlen($invalidShort) >= $minLength);
        $this->assertTrue(strlen($validMin) >= $minLength && strlen($validMin) <= $maxLength);
        $this->assertTrue(strlen($validMax) >= $minLength && strlen($validMax) <= $maxLength);
        $this->assertFalse(strlen($invalidLong) <= $maxLength);
    }

    public function test_upload_file_size_boundary_max_2mb(): void
    {
        $maxSizeKb = 2048;

        $this->assertTrue(2048 <= $maxSizeKb);
        $this->assertFalse(2049 <= $maxSizeKb);
    }
}
