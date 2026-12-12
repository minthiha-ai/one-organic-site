<?php

namespace App\Models\Concerns;

use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Photo handling shared by Product and ProductVariant.
 *
 * Both carry a `gallery` collection (the extra photos shown under the main
 * picture on the product page, copied from Shopee). The original upload is
 * kept untouched but never served: Shopee photos are 500-1024px and a camera
 * photo uploaded by hand can be 6240px wide, so each gets shrunken copies:
 *
 *   thumb  640px  shop cards (main picture only)
 *   detail 1000px product page main picture, schema.org, share previews
 *   strip  160px  the small thumbnails under the main picture (gallery only)
 *
 * Fit::Max shrinks to fit inside the box and never upscales a small source.
 * Conversions are queued (the default), so an upload isn't held up by image
 * processing; until a copy exists, getFirstMediaUrl() falls back to the
 * original URL, so nothing breaks in the meantime.
 *
 * @mixin HasMedia
 */
trait HasStorefrontPhotos
{
    /**
     * @param  string[]  $collections  collections that get a detail copy; every one except `gallery` also gets a thumb
     * @param  bool  $withStrip  also add the small `strip` copy, for the gallery collection
     */
    protected function addStorefrontConversions(array $collections, bool $withStrip): void
    {
        $sizes = ['detail' => [1000, 82, $collections]];
        if ($thumbOn = array_values(array_diff($collections, ['gallery']))) {
            $sizes['thumb'] = [640, 80, $thumbOn];
        }
        if ($withStrip) {
            $sizes['strip'] = [160, 75, ['gallery']];
        }

        foreach ($sizes as $name => [$box, $quality, $on]) {
            $conversion = $this->addMediaConversion($name)
                ->performOnCollections(...$on)
                ->fit(Fit::Max, $box, $box)
                ->quality($quality);

            // WebP keeps transparency (the jar photos are transparent PNGs)
            // at a fraction of the bytes. Skipped on a server whose image
            // driver can't encode it: without format() the conversion keeps
            // the source's own format, still resized — a failed encode would
            // otherwise leave no copy at all.
            if (self::canEncodeWebp()) {
                $conversion->format('webp');
            }
        }
    }

    private static function canEncodeWebp(): bool
    {
        if (config('media-library.image_driver') === 'imagick') {
            return extension_loaded('imagick') && \Imagick::queryFormats('WEBP') !== [];
        }

        return function_exists('imagewebp') && (gd_info()['WebP Support'] ?? false);
    }

    /**
     * The gallery photos in display order, as the API serves them. Each
     * falls back to the original upload until its resized copies exist.
     *
     * @return array<int, array{url: string, thumb_url: string}>
     */
    public function galleryPhotos(): array
    {
        return $this->getMedia('gallery')
            ->map(fn (Media $media) => [
                'url' => $media->hasGeneratedConversion('detail') ? $media->getUrl('detail') : $media->getUrl(),
                'thumb_url' => $media->hasGeneratedConversion('strip') ? $media->getUrl('strip') : $media->getUrl(),
            ])
            ->values()
            ->all();
    }
}
