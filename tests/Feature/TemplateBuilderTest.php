<?php

namespace Tests\Feature;

use App\Models\{Module, ModulePlacement, Template};
use App\Support\TemplateLayout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesSite;
use Tests\TestCase;

/** The page-builder JSON of a template: markup, validation, the security question, and the modules it creates. */
class TemplateBuilderTest extends TestCase
{
    use MakesSite, RefreshDatabase;

    private const JSON = '{"rows":[{"columns":[{"width":12,"tag":"section","attrs":{"class":"test","id":"a"},"part":"hero","modules":["richtext","news","news"]}]},{"columns":[{"width":8,"part":"side"},{"width":4}]}]}';

    private function body(string $layout = self::JSON, array $extra = []): array
    {
        return ['title' => 'B', 'name' => 'b', 'mode' => 'json', 'layout' => $layout, 'layout_css' => 1] + $extra;
    }

    public function test_the_json_becomes_markup_with_defaults(): void
    {
        $html = TemplateLayout::html(TemplateLayout::parse(self::JSON));

        $this->assertStringContainsString('<section class="cms-col cms-col-12 test" id="a">[{PART_hero}]</section>', $html);
        $this->assertStringContainsString('<div class="cms-col cms-col-8">[{PART_side}]</div>', $html);
        $this->assertStringContainsString('<div class="cms-col cms-col-4"></div>', $html);
        $this->assertStringStartsWith('<div class="cms-row">', $html);
    }

    public function test_bad_layouts_are_refused_with_a_persian_message(): void
    {
        foreach ([
            '{"rows":[{"tag":"script","columns":[{}]}]}',
            '{"rows":[{"columns":[{"modules":["news"]}]}]}',
            '{"rows":[{"columns":[{"part":"a","modules":["nope"]}]}]}',
            '{"rows":[{"columns":[{"part":"a"},{"part":"a"}]}]}',
            '{"rows":[{"columns":[{"widht":3}]}]}',
            '{"rows":[{"columns":[{"width":13}]}]}',
            '{"rows":[{"columns":[{"attrs":{"bad name":"x"}}]}]}',
            'not json',
        ] as $json) {
            try {
                TemplateLayout::parse($json);
                $this->fail("accepted: $json");
            } catch (\InvalidArgumentException $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
    }

    public function test_saving_generates_the_html_and_asks_before_keeping_risky_attributes(): void
    {
        $this->site();
        $this->actingAs($this->user('superadmin'));
        $risky = '{"rows":[{"attrs":{"onclick":"x()"},"columns":[{"part":"a"}]}]}';

        $this->post('/admin/templates', $this->body($risky))->assertSessionHas('layout_ask');
        $this->assertSame(0, Template::count());

        $this->post('/admin/templates', $this->body($risky, ['confirm_risky' => 1]))->assertSessionHasNoErrors();
        $t = Template::firstOrFail();
        $this->assertStringContainsString('onclick="x()"', $t->html); // kept as written
        $this->assertSame(['a'], $t->parts);

        $this->post('/admin/templates', $this->body('{"rows":[{"tag":"script","columns":[{}]}]}'))->assertSessionHasErrors('layout');
    }

    public function test_saving_an_existing_template_asks_what_to_do_with_the_modules(): void
    {
        $this->site();
        $this->actingAs($this->user('superadmin'));
        $this->post('/admin/templates', $this->body())->assertSessionHasNoErrors();
        $t = Template::firstOrFail();
        $page = $this->page('home', ['template_id' => $t->id]);
        $this->place($page, $this->module('Mine', ['type_key' => 'news']), 'hero');
        $kept = ModulePlacement::firstOrFail()->module_id;

        $this->put("/admin/templates/{$t->id}", $this->body())->assertSessionHas('layout_ask'); // no choice yet: nothing happens
        $this->assertSame(1, Module::count());

        $this->put("/admin/templates/{$t->id}", $this->body(extra: ['module_mode' => 'none']))->assertSessionHasNoErrors();
        $this->assertSame(1, Module::count());

        $this->put("/admin/templates/{$t->id}", $this->body(extra: ['module_mode' => 'keep']));
        $types = ModulePlacement::where('part_key', 'hero')->with('module')->get()->pluck('module.type_key')->sort()->values()->all();
        $this->assertSame(['news', 'news', 'richtext'], $types); // the existing news stays, the missing two are added
        $this->assertContains($kept, ModulePlacement::pluck('module_id')->all());

        $this->put("/admin/templates/{$t->id}", $this->body(extra: ['module_mode' => 'rebuild']));
        $this->assertSame(3, ModulePlacement::where('part_key', 'hero')->count());
        $this->assertNotContains($kept, ModulePlacement::pluck('module_id')->all());
        $this->assertNull(Module::find($kept)); // the replaced module went to the trash
    }

    public function test_a_new_page_with_the_template_gets_its_modules(): void
    {
        $this->site();
        $this->actingAs($this->user('superadmin'));
        $this->post('/admin/templates', $this->body())->assertSessionHasNoErrors();
        $t = Template::firstOrFail();

        $this->post('/admin/pages', ['name' => 'New', 'language' => 'fa', 'status' => 'draft', 'template_id' => $t->id])->assertSessionHasNoErrors();

        $this->assertSame(3, ModulePlacement::where('part_key', 'hero')->count());
    }

    public function test_the_generated_html_cannot_be_overwritten_by_hand_in_json_mode(): void
    {
        $this->site();
        $this->actingAs($this->user('superadmin'));

        $this->post('/admin/templates', $this->body(extra: ['html' => '<p>hand</p>']))->assertSessionHasNoErrors();

        $this->assertStringContainsString('cms-row', Template::firstOrFail()->html);
        $this->assertStringNotContainsString('hand', Template::firstOrFail()->html);
        $this->post('/admin/templates', ['title' => 'N', 'name' => 'n', 'mode' => 'json'])->assertSessionHasNoErrors();
        $this->assertStringContainsString('{PART_content}', Template::where('name', 'n')->firstOrFail()->html);
    }

    public function test_giving_a_page_another_json_template_asks_first(): void
    {
        $this->site();
        $this->actingAs($this->user('superadmin'));
        $this->post('/admin/templates', $this->body())->assertSessionHasNoErrors();
        $json = Template::firstOrFail();
        $page = $this->page('home', ['template_id' => $this->template('<main>[{PART_old}]</main>')->id]);
        $this->place($page, $this->module('Old'), 'old');
        $form = ['name' => 'home', 'language' => 'fa', 'status' => 'draft', 'template_id' => $json->id];

        $this->put("/admin/pages/{$page->id}", $form)->assertSessionHas('template_ask', ['hidden' => ['old'], 'modules' => true]);
        $this->assertNotSame($json->id, $page->fresh()->template_id);

        $this->put("/admin/pages/{$page->id}", $form + ['template_ok' => 1, 'module_mode' => 'none']);
        $this->assertSame($json->id, $page->fresh()->template_id);
        $this->assertSame(1, ModulePlacement::count()); // nothing added
    }

    public function test_the_grid_css_comes_with_a_json_template_unless_switched_off(): void
    {
        $site = $this->site();
        $this->actingAs($this->user('superadmin'));
        $this->post('/admin/templates', $this->body())->assertSessionHasNoErrors();
        $this->page('home', ['status' => 'published', 'template_id' => Template::firstOrFail()->id]);

        $this->assertStringContainsString('.cms-row{', $this->bundle($this->get('/fa/home')->getContent()));

        $site->update(['builder_css' => false]);
        $this->assertStringNotContainsString('.cms-row{', $this->bundle($this->get('/fa/home')->getContent()));
    }

    public function test_a_new_page_gets_a_json_template_named_like_it_with_header_content_footer(): void
    {
        $this->site();
        $this->actingAs($this->user('superadmin'));

        $this->post('/admin/pages', ['name' => 'About', 'title' => 'About us', 'language' => 'fa', 'status' => 'published', 'content' => '<p>hello</p>'])->assertSessionHasNoErrors();

        $t = Template::firstOrFail();
        $this->assertSame(['About us', 'About', 'json'], [$t->title, $t->name, $t->mode]);
        $this->assertSame(['header', 'content', 'footer'], $t->parts);
        $page = \App\Models\Page::firstOrFail();
        $this->assertSame($t->id, $page->template_id);
        $this->get('/fa/'.$page->slug)->assertOk()->assertSee('<header', false)->assertSee('<p>hello</p>', false);
    }

    private function bundle(string $html): string
    {
        preg_match('~/assets/[a-f0-9]{32}\.css~', $html, $m);

        return $m ? file_get_contents($this->get($m[0])->baseResponse->getFile()->getPathname()) : '';
    }
}
