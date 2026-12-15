<?php

/*
 * Author and Developer: Nikolay Reyzvikh (Николай Рейзвих).
 * Copyright (c) 2026 Nikolay Reyzvikh. All rights reserved.
 * Developed with the use of Claude.
 */

namespace App\Support;

/**
 * The picture of a link card, asked from its own site at the size the card shows it.
 *
 * Link card pictures are only linked, never copied (LinkPreview::imageUrl), so the reader's phone
 * downloads them as the publisher put them in og:image: 2 MB on Bon Appétit or Glamour, up to 7 MB
 * on the Jerusalem Post, for a card about 600 px wide. Many of these sites serve their pictures
 * through an image service that makes any size on request; asking it for a card-sized copy keeps
 * the picture on the publisher's server and cuts it to a few dozen KB. Any other address is left as it is.
 */
class CardImage
{
    /** Wide enough for the card on a phone with a sharp screen and in the feed column on a computer. */
    public const WIDTH = 960;

    public static function sized(?string $url, int $width = self::WIDTH): ?string
    {
        if ($url === null || $url === '') {
            return null;
        }

        // Condé Nast (Bon Appétit, Glamour, Allure, Vogue, The New Yorker…): /photos/{id}/master/pass/{name}
        // is the original; /photos/{id}/master/w_960,c_limit/{name} the same picture, no wider than 960.
        if (preg_match('~^(https://[^/]+/photos/[0-9a-f]{16,}/master/)pass/~i', $url, $m)) {
            return $m[1]."w_{$width},c_limit/".substr($url, strlen($m[0]));
        }

        // Cloudinary with a fixed crop (Jerusalem Post: c_fill,…,h_6048,w_8064): the same crop, scaled down.
        // Only the numbers change, because such sites often accept no transformation of their own.
        if (str_contains($url, '/image/upload/') && preg_match('~([,/])h_(\d+),w_(\d+)([,/])~', $url, $m) && (int) $m[3] > $width) {
            $height = max(1, (int) round($m[2] * $width / $m[3]));

            return str_replace($m[0], "{$m[1]}h_{$height},w_{$width}{$m[4]}", $url);
        }

        // WordPress uploads: hosts with an image service (WordPress VIP, Jetpack: Variety, TechCrunch…)
        // resize on ?w=; a plain WordPress server ignores the query and sends the picture as before.
        if (preg_match('~^https?://[^/?#]+/wp-content/uploads/[^?#]+\.(jpe?g|png|webp)$~i', $url)) {
            return $url.'?w='.$width;
        }

        return $url;
    }
}
