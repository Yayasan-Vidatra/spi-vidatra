<?php

namespace Tests\Feature\Jobs;

use App\Enums\RequestItemStatus;
use App\Jobs\CopyAcceptedRequestItem;
use App\Models\File;
use App\Models\RequestItem;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

/**
 * Job lama yang masih ada di antrean saat deploy Tahap 8d.
 */
class CopyAcceptedRequestItemTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_a_job_queued_before_the_deploy_finishes_without_making_a_copy(): void
    {
        $file = File::factory()->withVersion()->create();
        $item = RequestItem::factory()->withStatus(RequestItemStatus::Diterima)->create(['file_id' => $file->id, 'accepted_version_id' => $file->current_version_id]);
        config(['queue.default' => 'database']);
        CopyAcceptedRequestItem::dispatch($item);
        $this->assertDatabaseCount('jobs', 1);
        $fileCount = File::query()->count();

        $this->artisan('queue:work', ['connection' => 'database', '--once' => true])->assertSuccessful();

        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 0);
        $this->assertSame($fileCount, File::query()->count());
        $this->assertNull($item->fresh()->evidence_file_id);
    }

    public function test_a_job_for_a_removed_document_is_dropped_instead_of_failing(): void
    {
        $item = RequestItem::factory()->create();
        config(['queue.default' => 'database']);
        CopyAcceptedRequestItem::dispatch($item);
        $item->delete();

        $this->artisan('queue:work', ['connection' => 'database', '--once' => true])->assertSuccessful();

        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 0);
    }
}
