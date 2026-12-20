<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Exceptions\AiFailure;
use App\Services\Translation\ProtectedText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ProtectedTextTest extends TestCase
{
    public function test_restoring_terms_preserves_names_digits_amounts_and_formulas_across_reordering(): void
    {
        $sample = new ProtectedText('In Bahir Dar for 5 years. 350 ETB. 2x + 3 = 9.', ['Bahir Dar', '2x + 3 = 9', '350 ETB']);
        self::assertSame('In [[T0]] for [[T1]] years. [[T2]]. [[T3]].', $sample->text);
        self::assertSame('ለ5 ዓመት በBahir Dar። 350 ETB። 2x + 3 = 9።', $sample->restore('ለ[[T1]] ዓመት በ[[T0]]። [[T2]]። [[T3]]።'));
    }

    public static function invalidTags(): iterable
    {
        yield 'missing' => ['ዋጋው 400 ብር ነው'];
        yield 'duplicated' => ['[[T0]] [[T0]]'];
        yield 'unknown' => ['[[T0]] [[T1]]'];
        yield 'broken' => ['[[T0]] [[T'];
    }

    #[DataProvider('invalidTags')]
    public function test_invalid_placeholders_fail_closed(string $output): void
    {
        $sample = new ProtectedText('Rate 350 ETB', ['350 ETB']);
        $this->expectException(AiFailure::class);
        $sample->restore($output);
    }
}
