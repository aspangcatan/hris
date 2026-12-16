<?php

namespace Tests\Feature;

use App\Models\PromotionWork;
use App\Models\RelatedAccomplishment;
use App\Models\RelatedDuties;
use App\Models\RelatedWork;
use App\Models\User;
use Tests\TestCase;

/** Runs on the shared database (no rollback on MyISAM), so it removes its own rows. */
class WorkExperienceOutlineSaveTest extends TestCase
{
    private $application;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        $this->actingAs(User::findOrFail(1116));
        $this->application = new PromotionWork;
        $this->application->user_id = 1116;
        $this->application->position_applied = 'TEST OUTLINE';
        $this->application->date_applied = '2026-01-01';
        $this->application->save();
    }

    protected function tearDown(): void
    {
        foreach (RelatedWork::where('work_id', $this->application->id)->pluck('id') as $id) {
            RelatedAccomplishment::where('related_id', $id)->delete();
            RelatedDuties::where('related_id', $id)->delete();
            RelatedWork::where('id', $id)->delete();
        }
        $this->application->delete();
        parent::tearDown();
    }

    private function saveWork(array $duties, $id = 0)
    {
        return $this->postJson(route('insertRelatedWork'), [
            'id' => $id, 'work_id' => $this->application->id, 'duration' => 'January 1, 2020 - Present',
            'position' => 'NURSE', 'office' => 'WARD', 'supervisor' => 'HEAD', 'agency' => 'CSMC',
            'accomplishments' => [], 'duties' => $duties,
        ])->assertOk()->json();
    }

    private function savedDuties(): array
    {
        $results = $this->getJson(route('getRelatedWork', ['work_id' => $this->application->id]))->json('results');
        return array_column($results[0]['duties'], 'description');
    }

    /** @test */
    public function levels_survive_saving_editing_and_printing(): void
    {
        $saved = $this->saveWork([['level' => 1, 'text' => 'Old'], ['level' => 1, 'text' => 'Old 2']]);
        $this->assertSame(200, $saved['code'], json_encode($saved));

        $this->saveWork([
            ['level' => 1, 'text' => 'Act as officer'], ['level' => 2, 'text' => 'Lorem'], ['level' => 1, 'text' => 'Other'],
        ], $saved['id']);
        $this->assertSame(['Act as officer', "\tLorem", 'Other'], $this->savedDuties());

        $pdf = $this->get(route('printWorkExperience', ['work_id' => $this->application->id]));
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $this->saveWork([], $saved['id']);
        $this->assertSame([], $this->savedDuties());
    }

    /** @test */
    public function an_item_that_is_too_long_is_refused_and_keeps_the_saved_list(): void
    {
        $saved = $this->saveWork([['level' => 1, 'text' => 'Keep me']]);
        $refused = $this->saveWork([['level' => 1, 'text' => 'New'], ['level' => 2, 'text' => str_repeat('x', 255)]], $saved['id']);

        $this->assertSame(500, $refused['code']);
        $this->assertStringContainsString('Actual duties: item 2 is too long', $refused['message']);
        $this->assertSame(['Keep me'], $this->savedDuties());
    }
}
