<?php

use App\Support\Media\SignedUrlGenerator;

/*
 * Only the settings that differ from spatie/laravel-medialibrary's defaults
 * (vendor/spatie/laravel-medialibrary/config/media-library.php); the package
 * merges the rest in. Collections that hold private files pick their own
 * disk (receipts: Transaction::registerMediaCollections).
 */
return [

    // Signed, expiring URLs for media on private disks.
    'url_generator' => SignedUrlGenerator::class,

];
