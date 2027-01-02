<?php

namespace Tests\Unit\Services\Media;

use App\Services\Media\ListingGalleryImageProcessor;
use App\Services\Media\MediaTrashService;
use Illuminate\Http\Request;
use Tests\TestCase;
use DateTimeImmutable;
use Mockery;

class MediaTrashServiceTest extends TestCase
{
    public function test_trash_path_uses_entity_folder_and_date(): void
    {
        $service = app(MediaTrashService::class);
        $when = new DateTimeImmutable('2026-08-18 15:00:00');

        $this->assertSame(
            '_trash/guidings/42/2026-08-18/a.webp',
            $service->trashRelativePath('guidings/42/a.webp', $when)
        );
    }

    public function test_legacy_flat_paths_use_zero_entity_id(): void
    {
        $service = app(MediaTrashService::class);
        $when = new DateTimeImmutable('2026-08-18');

        $this->assertSame(
            '_trash/guidings-images/0/2026-08-18/a.webp',
            $service->trashRelativePath('guidings-images/a.webp', $when)
        );
    }

    public function test_expired_trash_paths_are_detected_from_date_segment(): void
    {
        $service = app(MediaTrashService::class);
        $cutoff = new DateTimeImmutable('2026-08-10');

        $this->assertTrue($service->isExpiredTrashPath('_trash/guidings/42/2026-08-01/a.webp', $cutoff));
        $this->assertFalse($service->isExpiredTrashPath('_trash/guidings/42/2026-08-18/a.webp', $cutoff));
        $this->assertFalse($service->isExpiredTrashPath('_trash/guidings/42/broken/a.webp', $cutoff));
    }

    public function test_protected_dates_keep_newest_two_per_entity(): void
    {
        $service = app(MediaTrashService::class);
        $paths = [
            '_trash/camps/28/2026-09-10/a.webp',
            '_trash/camps/28/2026-09-09/b.webp',
            '_trash/camps/28/2026-09-01/c.webp',
            '_trash/camps/28/2026-08-01/d.webp',
            '_trash/trips/1/2026-09-10/e.webp',
            '_trash/trips/1/2026-08-01/f.webp',
        ];

        $protected = $service->protectedDatesByEntity($paths, 2);

        $this->assertSame(['2026-09-10', '2026-09-09'], $protected['camps/28']);
        $this->assertSame(['2026-09-10', '2026-08-01'], $protected['trips/1']);
    }

    public function test_should_purge_never_removes_protected_dates(): void
    {
        $service = app(MediaTrashService::class);
        $paths = [
            '_trash/camps/28/2026-09-10/a.webp',
            '_trash/camps/28/2026-09-09/b.webp',
            '_trash/camps/28/2026-08-01/c.webp',
        ];
        $protected = $service->protectedDatesByEntity($paths, 2);
        $cutoff = new DateTimeImmutable('2026-09-20');

        $this->assertFalse($service->shouldPurgeTrashPath('_trash/camps/28/2026-09-10/a.webp', $cutoff, $protected));
        $this->assertFalse($service->shouldPurgeTrashPath('_trash/camps/28/2026-09-09/b.webp', $cutoff, $protected));
        $this->assertTrue($service->shouldPurgeTrashPath('_trash/camps/28/2026-08-01/c.webp', $cutoff, $protected));
    }

    public function test_keep_dates_defaults_to_at_least_two_from_config(): void
    {
        config(['media_storage.trash.keep_dates' => 2]);
        $this->assertSame(2, app(MediaTrashService::class)->keepDates());
    }

    public function test_unsynced_listing_update_does_not_queue_deletes(): void
    {
        $processor = app(ListingGalleryImageProcessor::class);
        $request = Request::create('/test', 'POST', [
            'is_update' => '1',
            'existing_images' => json_encode(['guidings/1/a.webp', 'guidings/1/b.webp']),
            'image_list' => '',
        ]);

        $result = $processor->process($request, 'guiding', 'tour-slug', 1);

        $this->assertNotNull($result);
        $this->assertSame(['guidings/1/a.webp', 'guidings/1/b.webp'], $result['gallery_images']);
        $this->assertSame([], $processor->takePendingDeletes());
    }

    public function test_basename_image_list_keeps_entity_folder_paths(): void
    {
        $processor = app(ListingGalleryImageProcessor::class);
        $request = Request::create('/test', 'POST', [
            'is_update' => '1',
            'existing_images' => json_encode(['guidings/1/photo.webp']),
            'image_list' => json_encode(['guidings-images/photo.webp']),
        ]);

        $result = $processor->process($request, 'guiding', 'tour-slug', 1);

        $this->assertNotNull($result);
        $this->assertSame(['guidings/1/photo.webp'], $result['gallery_images']);
        $this->assertSame([], $processor->takePendingDeletes());
    }

    public function test_gallery_update_captures_pre_update_snapshot_for_backup(): void
    {
        $processor = app(ListingGalleryImageProcessor::class);
        $request = Request::create('/test', 'POST', [
            'is_update' => '1',
            'existing_images' => json_encode(['camps/28/a.webp', 'camps/28/b.webp']),
            'image_list' => json_encode(['camps/28/a.webp']),
            'thumbnail_path' => 'camps/28/a.webp',
        ]);

        $processor->process($request, 'camp', 'camp-slug', 28);
        $snapshot = $processor->takePreUpdateGallerySnapshot();

        $this->assertContains('camps/28/a.webp', $snapshot);
        $this->assertContains('camps/28/b.webp', $snapshot);
    }

    public function test_unchanged_gallery_save_does_not_copy_live_files_to_trash(): void
    {
        $trash = Mockery::mock(MediaTrashService::class)->makePartial();
        $trash->shouldReceive('backupMany')->never();
        $trash->shouldReceive('trashMany')->once()->with([], Mockery::on(function ($keep) {
            return in_array('special-offers/1/a.webp', $keep, true)
                && in_array('special-offers/1/b.webp', $keep, true);
        }))->andReturn([]);

        $this->app->instance(MediaTrashService::class, $trash);

        $processor = $this->app->make(ListingGalleryImageProcessor::class);
        $request = Request::create('/test', 'POST', [
            'is_update' => '1',
            'existing_images' => json_encode(['special-offers/1/a.webp', 'special-offers/1/b.webp']),
            'image_list' => '',
            'thumbnail_path' => 'special-offers/1/a.webp',
        ]);

        $result = $processor->process($request, 'special_offer', 'offer-slug', 1);
        $this->assertNotNull($result);
        $this->assertSame(['special-offers/1/a.webp', 'special-offers/1/b.webp'], $result['gallery_images']);

        $trashed = $processor->trashPendingDeletesForGallery(
            $result['gallery_images'],
            $result['thumbnail_path']
        );

        $this->assertSame([], $trashed['backed_up']);
        $this->assertSame([], $trashed['trashed']);
    }

    public function test_removed_gallery_file_is_trashed_without_copying_kept_files(): void
    {
        $trash = Mockery::mock(MediaTrashService::class)->makePartial();
        $trash->shouldReceive('backupMany')->never();
        $trash->shouldReceive('trashMany')
            ->once()
            ->with(['special-offers/1/b.webp'], Mockery::type('array'))
            ->andReturn(['_trash/special-offers/1/2026-09-15/b.webp']);

        $this->app->instance(MediaTrashService::class, $trash);

        $processor = $this->app->make(ListingGalleryImageProcessor::class);
        $request = Request::create('/test', 'POST', [
            'is_update' => '1',
            'existing_images' => json_encode(['special-offers/1/a.webp', 'special-offers/1/b.webp']),
            'image_list' => json_encode(['special-offers/1/a.webp']),
            'thumbnail_path' => 'special-offers/1/a.webp',
        ]);

        $result = $processor->process($request, 'special_offer', 'offer-slug', 1);
        $this->assertSame(['special-offers/1/a.webp'], $result['gallery_images']);

        $trashed = $processor->trashPendingDeletesForGallery(
            $result['gallery_images'],
            $result['thumbnail_path']
        );

        $this->assertSame([], $trashed['backed_up']);
        $this->assertSame(['_trash/special-offers/1/2026-09-15/b.webp'], $trashed['trashed']);
    }
}
