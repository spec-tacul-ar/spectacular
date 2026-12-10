<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class CommentMigrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        (require database_path('migrations/0001_01_01_000012_create_comments_table.php'))->up();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('comments');

        parent::tearDown();
    }

    public function test_comments_are_exported_before_the_table_is_dropped(): void
    {
        Storage::fake('local');
        DB::table('comments')->insert([
            'id' => 42,
            'account_id' => 3,
            'project_id' => 5,
            'message' => "First line, \"quoted\"\nSecond line",
            'commentable_type' => 'feature',
            'commentable_id' => 7,
            'created_at' => '2026-01-02 03:04:05',
            'updated_at' => '2026-01-03 04:05:06',
        ]);

        $this->expectOutputString(str_repeat('Comments exported to ' . Storage::disk('local')->path('comments-export.csv') . PHP_EOL, 2));

        (require database_path('migrations/2026_12_09_170019_export_comments_to_private_csv.php'))->up();
        (require database_path('migrations/2026_12_09_170020_drop_comments_table.php'))->up();

        $files = Storage::disk('local')->files();
        $this->assertCount(1, $files);
        $this->assertSame('comments-export.csv', $files[0]);
        $stream = fopen(Storage::disk('local')->path($files[0]), 'r');
        $this->assertSame(['id', 'account_id', 'project_id', 'message', 'commentable_type', 'commentable_id', 'created_at', 'updated_at'], fgetcsv($stream, escape: ''));
        $this->assertSame(['42', '3', '5', "First line, \"quoted\"\nSecond line", 'feature', '7', '2026-01-02 03:04:05', '2026-01-03 04:05:06'], fgetcsv($stream, escape: ''));
        fclose($stream);
        $this->assertFalse(Schema::hasTable('comments'));
        (require database_path('migrations/2026_12_09_170020_drop_comments_table.php'))->down();
        (require database_path('migrations/2026_12_09_170019_export_comments_to_private_csv.php'))->down();

        $this->assertDatabaseHas('comments', [
            'id' => 42,
            'account_id' => 3,
            'project_id' => 5,
            'message' => "First line, \"quoted\"\nSecond line",
            'commentable_type' => 'feature',
            'commentable_id' => 7,
            'created_at' => '2026-01-02 03:04:05',
            'updated_at' => '2026-01-03 04:05:06',
        ]);
        Storage::disk('local')->assertMissing('comments-export.csv');

        (require database_path('migrations/2026_12_09_170019_export_comments_to_private_csv.php'))->up();
        Storage::disk('local')->assertExists('comments-export.csv');
    }

    public function test_invalid_export_is_preserved_when_rollback_fails(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('comments-export.csv', 'Invalid header');

        try {
            (require database_path('migrations/2026_12_09_170019_export_comments_to_private_csv.php'))->down();
            $this->fail('The rollback should fail for an invalid export.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Invalid comments export header', $exception->getMessage());
        }

        Storage::disk('local')->assertExists('comments-export.csv');
        $this->assertDatabaseCount('comments', 0);
    }

    public function test_empty_table_does_not_create_an_export(): void
    {
        Storage::fake('local');

        (require database_path('migrations/2026_12_09_170019_export_comments_to_private_csv.php'))->up();

        $this->assertSame([], Storage::disk('local')->files());
    }

    public function test_existing_export_is_not_overwritten(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('comments-export.csv', 'Existing export');
        DB::table('comments')->insert(['account_id' => 3, 'project_id' => 5, 'message' => 'Keep this']);

        try {
            (require database_path('migrations/2026_12_09_170019_export_comments_to_private_csv.php'))->up();
            $this->fail('The export should fail when the file already exists.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('already exists', $exception->getMessage());
        }

        $this->assertSame('Existing export', Storage::disk('local')->get('comments-export.csv'));
        $this->assertDatabaseHas('comments', ['message' => 'Keep this']);
    }

    public function test_rollback_restores_nullable_fields(): void
    {
        Storage::fake('local');
        DB::table('comments')->insert(['id' => 10, 'account_id' => 3, 'project_id' => 5, 'message' => 'Project comment']);
        $this->expectOutputString('Comments exported to ' . Storage::disk('local')->path('comments-export.csv') . PHP_EOL);

        (require database_path('migrations/2026_12_09_170019_export_comments_to_private_csv.php'))->up();
        (require database_path('migrations/2026_12_09_170020_drop_comments_table.php'))->up();
        (require database_path('migrations/2026_12_09_170020_drop_comments_table.php'))->down();
        (require database_path('migrations/2026_12_09_170019_export_comments_to_private_csv.php'))->down();

        $this->assertDatabaseHas('comments', ['id' => 10, 'message' => 'Project comment', 'commentable_id' => null, 'commentable_type' => null, 'created_at' => null, 'updated_at' => null]);
    }

    public function test_rollback_without_an_export_leaves_the_table_empty(): void
    {
        Storage::fake('local');

        (require database_path('migrations/2026_12_09_170019_export_comments_to_private_csv.php'))->down();

        $this->assertDatabaseCount('comments', 0);
    }

    public function test_failed_export_stops_before_the_table_is_dropped(): void
    {
        DB::table('comments')->insert(['account_id' => 3, 'project_id' => 5, 'message' => 'Keep this']);
        $disk = Mockery::mock();
        $disk->shouldReceive('exists')->once()->andReturn(false);
        $disk->shouldReceive('put')->once()->andReturn(false);
        Storage::shouldReceive('disk')->twice()->with('local')->andReturn($disk);

        try {
            (require database_path('migrations/2026_12_09_170019_export_comments_to_private_csv.php'))->up();
            $this->fail('The export should fail when the file cannot be saved.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Unable to save', $exception->getMessage());
        }

        $this->assertDatabaseHas('comments', ['message' => 'Keep this']);
    }
}
