<?php

return [

    'disk' => env('MEDIA_STORAGE_DISK', 'do_spaces'),

    'local_disk' => env('MEDIA_STORAGE_LOCAL_DISK', 'public'),

    /*
    | Private documents (guide certificates): never publicly readable, streamed to the owner
    | and admins through authorized routes only. Point at a private object-storage disk in
    | production if local storage is not shared across servers.
    */
    'private_disk' => env('MEDIA_PRIVATE_DISK', 'local'),

    /*
    | Force CDN bucket folder (production|staging). When empty, derived from APP_ENV
    | (production → production, everything else → staging). Use production locally
    | when browsing a production DB dump so listing images resolve.
    */
    'bucket_prefix' => env('MEDIA_BUCKET_PREFIX'),

    /*
    | URL generation: when true, managed media paths resolve straight to the DO CDN
    | URL with no remote HEAD/exists call (best for PageSpeed on listing pages).
    | Backend read/move/delete still use cached exists checks via exists_cache_ttl.
    */

    'url_skip_exists' => env('MEDIA_URL_SKIP_EXISTS', true),

    'exists_cache_ttl' => (int) env('MEDIA_EXISTS_CACHE_TTL', 86400),

    /*
    | Default ACL for new uploads on object storage (public-read = browser accessible).
    */

    'object_visibility' => env('MEDIA_OBJECT_VISIBILITY', 'public'),

    /*
    | Images uploaded from the admin WYSIWYG editor (RichEditor / Jodit): WebP, scaled down to max_width,
    | stored under {folder}/{Y}/{m}/{readable-name}-{random}.webp on the upload storage above. Deliberately
    | not a sitewide_folders entry: the orphan image scan doesn't look inside HTML content and would treat
    | these files as unreferenced.
    */
    'editor_images' => [
        'folder' => env('MEDIA_EDITOR_IMAGES_FOLDER', 'editor-images'),
        'max_width' => (int) env('MEDIA_EDITOR_IMAGES_MAX_WIDTH', 1600),
        'quality' => (int) env('MEDIA_EDITOR_IMAGES_QUALITY', 82),
        'max_upload_kb' => (int) env('MEDIA_EDITOR_IMAGES_MAX_UPLOAD_KB', 10240),
        'max_files' => (int) env('MEDIA_EDITOR_IMAGES_MAX_FILES', 10),
    ],

    /*
    | Recycle bin / backup for listing images. Live removals always copy into
    | `_trash/{folder}/{id}/{Y-m-d}/` before the live object is deleted.
    | Unchanged gallery saves do not snapshot every live file (that would stall
    | admin updates on object-storage round-trips). Purge keeps at least the last
    | `keep_dates` backup days per entity.
    */
    'trash' => [
        'root' => env('MEDIA_TRASH_ROOT', '_trash'),
        'retention_days' => (int) env('MEDIA_TRASH_RETENTION_DAYS', 14),
        'keep_dates' => (int) env('MEDIA_TRASH_KEEP_DATES', 2),
        'backup_before_gallery_update' => env('MEDIA_BACKUP_BEFORE_GALLERY_UPDATE', true),
        'delete_live_after_backup' => env('MEDIA_DELETE_LIVE_AFTER_BACKUP', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Listing folder names inside the bucket (after staging/ or production/)
    |--------------------------------------------------------------------------
    |
    | Pattern: {folder}/{entity-id}/{filename}.webp
    | Temp uploads (before id exists): {folder}/temp/{filename}.webp
    |
    */

    'listing_folders' => [
        // 'guiding' => 'assets/images/guidings',
        'guiding' => 'guidings',
        'vacation' => 'vacations',
        'accommodation' => 'accommodations',
        'camp' => 'camps',
        'rental_boat' => 'rental-boats',
        'special_offer' => 'special-offers',
        'trip' => 'trips',
    ],

    /*
    | Per-listing upload behaviour for ListingGalleryImageProcessor.
    */

    'listing_upload' => [
        'accommodation' => [
            'temp_slug' => 'temp-accommodation',
            'thumbnail' => 'primary_index',
        ],
        'camp' => [
            'temp_slug' => 'temp-camp',
            'thumbnail' => 'requested_path',
            'cropped' => true,
            'empty_returns_null' => true,
        ],
        'rental_boat' => [
            'temp_slug' => 'temp-rental-boat',
            'thumbnail' => 'primary_index',
        ],
        'special_offer' => [
            'temp_slug' => 'temp-special-offer',
            'thumbnail' => 'requested_path',
            'cropped' => true,
            'empty_returns_null' => true,
        ],
        'trip' => [
            'temp_slug' => 'temp-trip',
            'thumbnail' => 'primary_index',
            'cropped' => true,
            'empty_returns_null' => true,
        ],
        'vacation' => [
            'temp_slug' => 'temp-vacation',
            'thumbnail' => 'primary_index',
        ],
    ],

    /*
    | Legacy flat folders still resolved for reads / relocation of old files.
    */

    'legacy_listing_folders' => [
        'guiding' => ['guidings-images', 'guidings'],
        'vacation' => ['vacations-images'],
        'camp' => ['camps-images'],
        'rental_boat' => ['rental-boats-images'],
        'special_offer' => ['special-offers-images'],
        'trip' => ['trips-images'],
    ],

    /*
    | Root directory segment → listing key (includes legacy roots).
    */

    'directories' => [
        'guidings' => 'guiding',
        'vacations' => 'vacation',
        'accommodations' => 'accommodation',
        'camps' => 'camp',
        'rental-boats' => 'rental_boat',
        'special-offers' => 'special_offer',
        'trips' => 'trip',
        'guidings-images' => 'guiding',
        'assets/images/guidings' => 'guiding',
        'vacations-images' => 'vacation',
        'camps-images' => 'camp',
        'rental-boats-images' => 'rental_boat',
        'special-offers-images' => 'special_offer',
        'trips-images' => 'trip',
    ],

    'sitewide_folders' => [
        'listing_media' => [
            'guidings' => [
                'listing' => 'guiding',
                'migrate' => true,
                'notes' => 'Transitional guidings/{id}/ paths (prefer assets/images/guidings/{id}/)',
            ],
            'vacations' => [
                'listing' => 'vacation',
                'migrate' => true,
            ],
            'accommodations' => [
                'listing' => 'accommodation',
                'migrate' => true,
            ],
            'camps' => [
                'listing' => 'camp',
                'migrate' => true,
            ],
            'rental-boats' => [
                'listing' => 'rental_boat',
                'migrate' => true,
            ],
            'special-offers' => [
                'listing' => 'special_offer',
                'migrate' => true,
            ],
            'trips' => [
                'listing' => 'trip',
                'migrate' => true,
            ],
            'guidings-images' => [
                'listing' => 'guiding',
                'migrate' => true,
                'notes' => 'Legacy flat guidings-images/* paths',
            ],
            'assets/images/guidings' => [
                'listing' => 'guiding',
                'migrate' => true,
                'notes' => 'assets/images/guidings/{id}/filename.webp',
            ],
            'vacations-images' => [
                'listing' => 'vacation',
                'migrate' => true,
                'notes' => 'Legacy flat paths',
            ],
        ],

        'legacy_guiding' => [
            'assets/guides' => [
                'listing' => 'guiding',
                'migrate' => false,
            ],
        ],

        'model_image_trait' => [
            'assets/guidings' => ['migrate' => false],
        ],

        'blog' => [
            'blog' => [
                'migrate' => true,
                'notes' => 'Blog images (includes blog/contents, blog/city, etc.)',
            ],
            'newblog' => [
                'migrate' => true,
                'notes' => 'Guide blog (newblog) post images',
            ],
            'blog/contents' => [
                'migrate' => false,
                'notes' => 'Covered by parent blog/ sync',
            ],
        ],

        'category_seo' => [
            'category' => ['migrate' => false],
        ],

        'flags' => [
            'flags' => [
                'migrate' => true,
                'notes' => 'Country/language flag icons (ISO 3166-1 alpha-2, lowercase filenames), also mirrored under public/flags for local fallback',
            ],
        ],

        'profiles' => [
            'images' => [
                'migrate' => true,
                'notes' => 'General site images under public/images',
            ],
            'uploads' => [
                'migrate' => true,
                'notes' => 'User uploads under public/uploads (includes profile_images)',
            ],
            'uploads/profile_images' => ['migrate' => false],
        ],

        'local_only' => [
            'cache/guidings' => ['migrate' => false],
            'files' => ['migrate' => false],
            'assets/prompts' => ['migrate' => false],
        ],
    ],

];
