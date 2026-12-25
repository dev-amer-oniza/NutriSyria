<?php

namespace Tests\Unit;

use App\Support\SourceNote;
use PHPUnit\Framework\TestCase;

class SourceNoteTest extends TestCase
{
    public function test_the_note_is_read_without_the_importers_marks(): void
    {
        $this->assertSame(['Beans, kidney, red, mature seeds, cooked, boiled, with salt'],
            SourceNote::parts('FDC: Beans, kidney, red, mature seeds, cooked, boiled, with salt (published 2019-04-01)'));
        $this->assertSame(['مقاربة: زبادي يوناني بدل اللبنة', 'Yogurt, Greek, plain, whole milk'],
            SourceNote::parts('مقاربة: زبادي يوناني بدل اللبنة | FDC: Yogurt, Greek, plain, whole milk (published ?)'));
        $this->assertSame(['المصدر: ملصق حبة البركة'], SourceNote::parts('المصدر: ملصق حبة البركة'));
        $this->assertSame([], SourceNote::parts(null));
        $this->assertSame([], SourceNote::parts(" \n "));
    }

    public function test_the_admins_reason_for_approving_it_stays_with_the_admins(): void
    {
        $this->assertSame(['Lentils, dry'], SourceNote::parts("FDC: Lentils, dry (published 2020-01-01)\nاعتُمد رغم التنبيه (سامر) [ناقص]: مراجع"));
        $this->assertSame([], SourceNote::parts('اعتُمد رغم التنبيه (سامر) [ناقص]: مراجع'));
    }
}
