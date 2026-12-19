<?php

namespace App\Support\Media;

use Spatie\MediaLibrary\Support\UrlGenerator\DefaultUrlGenerator;

/**
 * Media on a private disk (receipts) gets a short-lived signed URL wherever
 * a URL is asked for: the API's `receipt.url`, the website's `original_url`
 * and the admin panel's links. Media on public disks is unchanged.
 */
class SignedUrlGenerator extends DefaultUrlGenerator
{
    /** Long enough to look at a receipt; clients fetch a fresh one with the transaction. */
    public const MINUTES = 60;

    public function getUrl(): string
    {
        if (config("filesystems.disks.{$this->getDiskName()}.visibility") !== 'private') {
            return parent::getUrl();
        }

        return $this->getTemporaryUrl(now()->addMinutes(self::MINUTES));
    }
}
