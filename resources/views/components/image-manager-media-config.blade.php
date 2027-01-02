@use('App\Services\Media\MediaEnvironmentResolver')
@use('App\Services\Media\MediaWriteStorageResolver')
@php
    $mediaUsesObjectStorage = app(MediaWriteStorageResolver::class)->usesObjectStorage();
    $mediaCdnBase = $mediaUsesObjectStorage
        ? rtrim((string) config('filesystems.disks.' . config('media_storage.disk', 'do_spaces') . '.url', ''), '/')
        : '';
    $mediaEnvPrefix = $mediaUsesObjectStorage
        ? app(MediaEnvironmentResolver::class)->bucketPrefix()
        : '';
    $mediaLocalBase = rtrim(url('/'), '/');
@endphp
<script>
    window.mediaUsesObjectStorage = @json($mediaUsesObjectStorage);
    window.mediaCdnBase = @json($mediaCdnBase);
    window.mediaEnvPrefix = @json($mediaEnvPrefix);
    window.mediaLocalBase = @json($mediaLocalBase);
</script>
