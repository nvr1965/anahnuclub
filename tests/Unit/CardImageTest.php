<?php

/*
 * Author and Developer: Nikolay Reyzvikh (Николай Рейзвих).
 * Copyright (c) 2026 Nikolay Reyzvikh. All rights reserved.
 * Developed with the use of Claude.
 */

namespace Tests\Unit;

use App\Support\CardImage;
use PHPUnit\Framework\TestCase;

class CardImageTest extends TestCase
{
    public function test_conde_nast_originals_are_asked_at_the_card_width()
    {
        $this->assertSame(
            'https://assets.bonappetit.com/photos/6b19e26692f064cbda4a550e/master/w_960,c_limit/Califa%20HR.jpg',
            CardImage::sized('https://assets.bonappetit.com/photos/6b19e26692f064cbda4a550e/master/pass/Califa%20HR.jpg'),
        );
    }

    public function test_a_fixed_cloudinary_crop_is_scaled_down_keeping_its_shape()
    {
        $this->assertSame(
            'https://images.jpost.com/image/upload/f_auto,fl_lossy/q_auto/c_fill,g_faces:center,h_720,w_960/740766',
            CardImage::sized('https://images.jpost.com/image/upload/f_auto,fl_lossy/q_auto/c_fill,g_faces:center,h_6048,w_8064/740766'),
        );
        // Already small enough: left alone.
        $small = 'https://images.jpost.com/image/upload/f_auto/c_fill,h_400,w_600/1';
        $this->assertSame($small, CardImage::sized($small));
    }

    public function test_wordpress_uploads_get_a_width_and_everything_else_stays()
    {
        $this->assertSame('https://variety.com/wp-content/uploads/2026/12/shot.png?w=960', CardImage::sized('https://variety.com/wp-content/uploads/2026/12/shot.png'));
        $this->assertSame('https://site.com/wp-content/uploads/a.jpg?resize=1', CardImage::sized('https://site.com/wp-content/uploads/a.jpg?resize=1'));
        $this->assertSame('https://ichef.bbci.co.uk/ace/ws/240/x.jpg', CardImage::sized('https://ichef.bbci.co.uk/ace/ws/240/x.jpg'));
        $this->assertNull(CardImage::sized(null));
        $this->assertNull(CardImage::sized(''));
    }
}
