<?php

namespace Tests\Feature;

use Tests\TestCase;

class WorkExperienceOutlinePrintTest extends TestCase
{
    private function renderSheet(array $duties): string
    {
        return view('pdf.work_experience', ['related_work' => [[
            'duration' => 'January 1, 2020 - Present',
            'position' => 'NURSE II',
            'office_unit' => 'WARD',
            'supervisor' => 'HEAD',
            'agency' => 'CSMC',
            'accomplishments' => [['description' => 'Flat item']],
            'duties' => array_map(function ($d) { return ['description' => $d]; }, $duties),
        ]]])->render();
    }

    /** @test */
    public function sub_items_print_as_an_outline(): void
    {
        $html = $this->renderSheet(['Act as <officer>', "\tLorem", 'Something']);

        $this->assertStringContainsString('<span class="we-marker">A.</span>Act as &lt;officer&gt;', $html);
        $this->assertStringContainsString('<span class="we-marker">1.</span>Lorem', $html);
        $this->assertStringContainsString('<span class="we-marker">B.</span>Something', $html);
        $this->assertStringContainsString('<span class="we-bullet">&bull;</span>Flat item', $html);
    }

    /** @test */
    public function flat_lists_still_print_as_bullets(): void
    {
        $html = $this->renderSheet(['One', 'Two']);

        $this->assertStringContainsString('<span class="we-bullet">&bull;</span>One', $html);
        $this->assertStringNotContainsString('class="we-marker"', $html);
    }
}
