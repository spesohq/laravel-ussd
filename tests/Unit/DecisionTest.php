<?php

namespace Speso\Ussd\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Speso\Ussd\Contracts\Decision;
use Speso\Ussd\Decisions\Between;
use Speso\Ussd\Decisions\GreaterThan;
use Speso\Ussd\Decisions\GreaterThanOrEqualTo;
use Speso\Ussd\Decisions\LessThan;
use Speso\Ussd\Decisions\LessThanOrEqualTo;
use Speso\Ussd\Decisions\NotBetween;

final class DecisionTest extends TestCase
{
    /** @dataProvider data_between_decision */
    #[DataProvider('data_between_decision')]
    public function test_between_decision_works($value, $bool)
    {
        $decision = new Between(5, 10);

        $this->assertEquals($decision->decide($value), $bool);
    }

    public static function data_between_decision()
    {
        return [
            [5, true],
            [10, true],
            [7, true],
            [1, false],
            [11, false],
        ];
    }

    /** @dataProvider data_number_decisions */
    #[DataProvider('data_number_decisions')]
    public function test_number_decisions_do_not_match_input_that_is_not_a_number(Decision $decision)
    {
        $this->assertTrue($decision->decide('7'));
        $this->assertTrue($decision->decide('7.5'));

        foreach (['', '1#', '7#', '7*', '#', 'abc', '7abc'] as $input) {
            $this->assertFalse($decision->decide($input), "Matched [{$input}].");
        }
    }

    public static function data_number_decisions()
    {
        return [
            [new Between(1, 100)],
            [new Between('1', '100')],
            [new GreaterThan(5)],
            [new GreaterThanOrEqualTo(5)],
            [new LessThan(10)],
            [new LessThanOrEqualTo(10)],
        ];
    }

    public function test_not_between_decision_matches_everything_between_does_not()
    {
        $decision = new NotBetween(1, 100);

        $this->assertFalse($decision->decide('50'));

        foreach (['0', '101', '50#', 'abc', ''] as $input) {
            $this->assertTrue($decision->decide($input), "Did not match [{$input}].");
        }
    }

    public function test_text_can_still_be_compared_alphabetically()
    {
        $this->assertTrue((new Between('a', 'f'))->decide('c'));
        $this->assertFalse((new Between('a', 'f'))->decide('z'));
    }
}
