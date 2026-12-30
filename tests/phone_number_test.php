<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace paygw_mpesa;

use paygw_mpesa\local\phone_number;

/**
 * Tests for Kenyan phone normalisation.
 *
 * @package    paygw_mpesa
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \paygw_mpesa\local\phone_number
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\paygw_mpesa\local\phone_number::class)]
final class phone_number_test extends \basic_testcase {
    /**
     * Valid inputs.
     *
     * @return array
     */
    public static function valid_provider(): array {
        return [
            '07xx' => ['0712345678', '254712345678'],
            '01xx' => ['0110345678', '254110345678'],
            'spaces' => ['0712 345 678', '254712345678'],
            'dashes' => ['0712-345-678', '254712345678'],
            '+2547xx' => ['+254712345678', '254712345678'],
            '+254 spaced' => ['+254 712 345 678', '254712345678'],
            '2547xx' => ['254712345678', '254712345678'],
            '2541xx' => ['254110345678', '254110345678'],
            'no prefix' => ['712345678', '254712345678'],
            'surrounding whitespace' => ['  0722000000 ', '254722000000'],
        ];
    }

    /**
     * Invalid inputs.
     *
     * @return array
     */
    public static function invalid_provider(): array {
        return [
            'empty' => [''],
            'landline 020' => ['0201234567'],
            'too short' => ['071234567'],
            'too long' => ['07123456789'],
            'other country' => ['+255712345678'],
            'letters' => ['07123abc78'],
            'two plus signs' => ['++254712345678'],
            'quote characters' => ["0712345678' OR 1=1"],
            '08 prefix' => ['0812345678'],
        ];
    }

    /**
     * Valid Kenyan numbers normalise to 2547XXXXXXXX / 2541XXXXXXXX.
     *
     * @param string $input
     * @param string $expected
     * @dataProvider valid_provider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('valid_provider')]
    public function test_valid_numbers_normalise(string $input, string $expected): void {
        $this->assertSame($expected, phone_number::normalise($input));
    }

    /**
     * Invalid numbers are rejected.
     *
     * @param string $input
     * @dataProvider invalid_provider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalid_provider')]
    public function test_invalid_numbers_are_rejected(string $input): void {
        $this->assertNull(phone_number::normalise($input));
    }

    public function test_mask(): void {
        $this->assertSame('2547•••••678', phone_number::mask('254712345678'));
    }
}
