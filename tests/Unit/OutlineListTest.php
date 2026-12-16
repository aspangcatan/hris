<?php

namespace Tests\Unit;

use App\Services\OutlineList;
use PHPUnit\Framework\TestCase;

class OutlineListTest extends TestCase
{
    private function markers(array $descriptions): array
    {
        return array_column(OutlineList::rows($descriptions), 'marker');
    }

    /** @test */
    public function a_flat_list_keeps_bullets(): void
    {
        $this->assertSame(['•', '•'], $this->markers(['One', 'Two']));
    }

    /** @test */
    public function a_list_with_sub_items_is_lettered_and_numbered_with_restart(): void
    {
        $rows = OutlineList::rows(['Duties', "\tOne", "\tTwo", 'Other', "\tThree"]);

        $this->assertSame(['A.', '1.', '2.', 'B.', '1.'], array_column($rows, 'marker'));
        $this->assertSame([1, 2, 2, 1, 2], array_column($rows, 'level'));
        $this->assertSame('One', $rows[1]['text']);
    }

    /** @test */
    public function a_leading_sub_item_is_promoted(): void
    {
        $this->assertSame(['A.', '1.'], $this->markers(["\tOne", "\tTwo"]));
        $this->assertSame(['•'], $this->markers(["\tOnly"]));
    }

    /** @test */
    public function letters_continue_after_z(): void
    {
        $markers = $this->markers(array_merge(array_fill(0, 27, 'x'), ["\ty"]));
        $this->assertSame('Z.', $markers[25]);
        $this->assertSame('AA.', $markers[26]);
    }

    /** @test */
    public function submitted_items_become_stored_descriptions(): void
    {
        $this->assertSame(
            ['Duties', "\tOne", 'Plain string'],
            OutlineList::toDescriptions([
                ['level' => 2, 'text' => ' Duties '],
                ['level' => 2, 'text' => 'One'],
                ['level' => 1, 'text' => '  '],
                ['level' => 1, 'text' => null],
                'Plain string',
            ])
        );
        $this->assertSame([], OutlineList::toDescriptions(null));
    }

    /** @test */
    public function the_first_item_over_the_column_limit_is_reported(): void
    {
        $this->assertNull(OutlineList::firstTooLong(['a', str_repeat('ñ', 255)]));
        $this->assertSame(2, OutlineList::firstTooLong(['a', "\t" . str_repeat('b', 255)]));
    }
}
