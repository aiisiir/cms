<?php

namespace Tests\Unit;

use App\Models\Revision;
use PHPUnit\Framework\TestCase;

class RevisionDiffTest extends TestCase
{
    public function test_diff_lists_only_changed_fields_including_added_and_removed_ones(): void
    {
        $old = new Revision(['data' => ['title' => 'a', 'slug' => 's', 'icon' => 'x']]);
        $new = new Revision(['data' => ['title' => 'b', 'slug' => 's', 'summary' => 'y']]);

        $this->assertSame(['title' => ['a', 'b'], 'icon' => ['x', null], 'summary' => [null, 'y']], $old->diff($new));
    }

    public function test_identical_snapshots_have_an_empty_diff(): void
    {
        $r = new Revision(['data' => ['title' => 'a']]);
        $this->assertSame([], $r->diff(new Revision(['data' => ['title' => 'a']])));
    }
}
