<?php

namespace App\Services\Brands;

use App\Models\Brand;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Renderer\Color\Rgb;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\Fill;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * A restaurant's QR code (the owner's decisions 1a 2a 3a): it points at the short address
 * /r/{id}, which sends the scanner on to the restaurant's page, so a printed code keeps working
 * whatever that page's address becomes. Nothing is stored: the address is built from APP_URL
 * every time, so a new domain gives new codes.
 */
class BrandQr
{
    /** The identity's pine (#0f3d32) on white: dark enough for any phone to read. */
    private const INK = [15, 61, 50];

    /** The address the code holds: APP_URL + /r/{id}. */
    public function url(Brand $brand): string
    {
        return rtrim((string) config('app.url'), '/').'/r/'.$brand->id;
    }

    /** The address to print under the code: its page by its English name, or the short one without a name. */
    public function pageUrl(Brand $brand): string
    {
        return $brand->slug
            ? rtrim((string) config('app.url'), '/').'/restaurants/'.$brand->slug
            : $this->url($brand);
    }

    /** The card's cream (#f7f2ec), for the code printed on it. */
    public const CREAM = [247, 242, 236];

    /**
     * The code as an SVG, square, with the quiet margin scanners need around it: on white for the
     * download, or on the card's own paper colour (light enough for any phone to read).
     *
     * @param  array{int, int, int}  $paper
     */
    public function svg(Brand $brand, int $size = 480, array $paper = [255, 255, 255]): string
    {
        $style = new RendererStyle(
            $size,
            margin: 2,
            fill: Fill::uniformColor(new Rgb(...$paper), new Rgb(...self::INK)),
        );

        $svg = (new Writer(new ImageRenderer($style, new SvgImageBackEnd)))
            ->writeString($this->url($brand), 'UTF-8', ErrorCorrectionLevel::M());

        // Drop the XML prolog, so the SVG can sit inside an HTML page as well as stand alone.
        return trim((string) preg_replace('/^<\?xml[^>]*\?>/', '', $svg));
    }

    /** A file name for the download: the brand's id, never its (Arabic) name. */
    public function fileName(Brand $brand): string
    {
        return 'nutrisyria-qr-'.$brand->id.'.svg';
    }
}
