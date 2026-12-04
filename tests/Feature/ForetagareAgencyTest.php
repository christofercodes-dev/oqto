<?php

namespace Tests\Feature;

use App\Services\Foretagare\FeatureCatalog;
use Statamic\Facades\Entry;
use Tests\TestCase;

class ForetagareAgencyTest extends TestCase
{
    protected const PREFIX = 'zz-test-';

    /**
     * @var array<int, \Statamic\Contracts\Entries\Entry>
     */
    protected array $created = [];

    protected function tearDown(): void
    {
        foreach ($this->created as $entry) {
            $entry->delete();
        }

        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function feature(string $slug, array $data = [], bool $published = true): \Statamic\Contracts\Entries\Entry
    {
        $entry = Entry::make()
            ->collection(FeatureCatalog::FEATURES)
            ->slug(self::PREFIX.$slug)
            ->published($published)
            ->data(array_merge([
                'title' => ucfirst($slug),
                'short_description' => 'Kort om '.$slug,
                'benefits' => [['title' => 'Fördel för '.$slug, 'text' => 'Förklaring av '.$slug]],
            ], $data));

        $entry->save();

        return $this->created[] = $entry;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function agency(string $slug, array $data = [], bool $published = true): \Statamic\Contracts\Entries\Entry
    {
        $entry = Entry::make()
            ->collection(FeatureCatalog::AGENCIES)
            ->slug(self::PREFIX.$slug)
            ->published($published)
            ->data(array_merge(['title' => 'Byrå '.$slug, 'brand_color' => '#123456'], $data));

        $entry->save();

        return $this->created[] = $entry;
    }

    public function test_for_foretagare_lists_published_features_in_order(): void
    {
        $this->feature('bbb', ['title' => 'Bokföring', 'order' => 2]);
        $this->feature('aaa', ['title' => 'Fakturering', 'order' => 1]);
        $this->feature('ccc', ['title' => 'Dold funktion'], published: false);

        $response = $this->get('/for-foretagare')->assertOk();

        $response->assertSee('Fakturering')->assertSee('Bokföring')->assertDontSee('Dold funktion');
        $response->assertSeeInOrder(['Fakturering', 'Bokföring']);
        $response->assertSee('href="/for-foretagare/'.self::PREFIX.'aaa"', false);
        $response->assertDontSee('is-branded', false);
        // För företagare är tillfälligt dolt för sökmotorer (config/seo.php). Byt till
        // assertFalse(...has('X-Robots-Tag')) när sidorna ska lanseras.
        $this->assertStringContainsString('noindex', (string) $response->headers->get('X-Robots-Tag'));
    }

    public function test_a_feature_page_shows_its_content_and_unpublished_ones_are_gone(): void
    {
        $this->feature('a', ['title' => 'Fakturering', 'short_description' => 'Skicka fakturor']);
        $this->feature('b', ['title' => 'Dold'], published: false);

        $this->get('/for-foretagare/'.self::PREFIX.'a')
            ->assertOk()
            ->assertSee('Fakturering')
            ->assertSee('Skicka fakturor')
            ->assertSee('Vad den gör')
            ->assertSee('Fördel för a')
            ->assertDontSee('Boka demo');

        $this->get('/for-foretagare/'.self::PREFIX.'b')->assertNotFound();
    }

    public function test_an_agency_lists_only_its_selected_features_in_its_order(): void
    {
        $a = $this->feature('a', ['title' => 'Fakturering', 'order' => 1]);
        $b = $this->feature('b', ['title' => 'Bokföring', 'order' => 2]);
        $this->feature('c', ['title' => 'Lön', 'order' => 3]);

        $this->agency('winwin', ['title' => 'Win Win', 'features' => [$b->id(), $a->id()]]);

        $response = $this->get('/byra/'.self::PREFIX.'winwin')->assertOk();

        $response->assertSee('Win Win')
            ->assertDontSee('Lön')
            ->assertSeeInOrder(['Bokföring', 'Fakturering'])
            ->assertSee('Funktioner för dig som är kund hos Win Win')
            ->assertSee('href="/byra/'.self::PREFIX.'winwin/'.self::PREFIX.'a"', false);
    }

    public function test_an_agency_without_a_selection_shows_every_feature(): void
    {
        $this->feature('a', ['title' => 'Fakturering']);
        $this->feature('b', ['title' => 'Bokföring']);
        $this->feature('c', ['title' => 'Dold'], published: false);

        $this->agency('alla');

        $this->get('/byra/'.self::PREFIX.'alla')
            ->assertOk()
            ->assertSee('Fakturering')
            ->assertSee('Bokföring')
            ->assertDontSee('Dold');
    }

    public function test_interactive_demos_are_shown_on_the_feature_page_and_under_agencies(): void
    {
        $feature = $this->feature('demo', [
            'title' => 'Fakturering',
            'demos' => [
                ['type' => 'invoice-desktop', 'title' => 'Skapa faktura på dator', 'text' => 'Fyra steg', 'next_text' => 'Klicka här för att se påminnelserna'],
                ['type' => 'reminders', 'title' => 'Skicka påminnelser', 'text' => ''],
            ],
        ]);
        $this->feature('utan', ['title' => 'Bokföring']);

        $this->agency('winwin', ['features' => [$feature->id()]]);

        foreach (['/for-foretagare/'.self::PREFIX.'demo', '/byra/'.self::PREFIX.'winwin/'.self::PREFIX.'demo'] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertSee('Prova själv')
                ->assertSee('data-demo="invoice-desktop"', false)
                ->assertSee('data-demo="reminders"', false)
                ->assertDontSee('data-demo="invoice-mobile"', false)
                ->assertSeeInOrder(['Skapa faktura på dator', 'Skicka påminnelser'])
                // Guiden: en stegindikator, ett steg i taget och knappen till nästa steg.
                ->assertSee('data-demo-wizard', false)
                ->assertSee('data-wiz-full', false)
                ->assertSee('Helskärm')
                ->assertSee('Steg 1 av 2')
                ->assertSee('Steg 2 av 2')
                ->assertSee('data-wiz-go="2"', false)
                ->assertSee('Klicka här för att se påminnelserna')
                ->assertSee('Börja om från steg 1');
        }

        $this->get('/for-foretagare/'.self::PREFIX.'utan')
            ->assertOk()
            ->assertDontSee('Prova själv')
            ->assertDontSee('data-demo-wizard', false)
            ->assertDontSee('data-demo=', false);
    }

    public function test_every_demo_type_in_the_blueprint_has_a_script_module(): void
    {
        $options = array_keys(\Statamic\Facades\Collection::find(FeatureCatalog::FEATURES)
            ->entryBlueprint('funktion')
            ->field('demos')
            ->fieldtype()
            ->fields()
            ->get('type')
            ->get('options'));

        $this->assertEqualsCanonicalizing(['invoice-desktop', 'invoice-mobile', 'reminders', 'migration', 'migration-check', 'payments', 'tax-account', 'invoice-live', 'app-balance', 'app-sign', 'app-attest'], $options);

        $loader = file_get_contents(resource_path('js/demos/index.js'));

        $this->assertFileExists(resource_path('js/demos/wizard.js'));
        $this->assertStringContainsString("import('./wizard.js')", $loader);

        foreach ($options as $type) {
            $this->assertStringContainsString("import('./{$type}.js')", $loader, "Demot \"{$type}\" saknas i resources/js/demos/index.js");
            $this->assertFileExists(resource_path("js/demos/{$type}.js"));
        }
    }

    public function test_the_agency_feature_page_shows_the_same_content_with_the_agencys_branding(): void
    {
        $feature = $this->feature('a', [
            'title' => 'Fakturering',
            'short_description' => 'Skicka fakturor',
        ]);

        $this->agency('winwin', [
            'title' => 'Win Win',
            'features' => [$feature->id()],
            'brand_color' => '#123456',
            'contact_url' => 'https://winwin.example/kontakt',
            'cta_label' => 'Prata med oss',
        ]);

        $original = $this->get('/for-foretagare/'.self::PREFIX.'a')->assertOk();
        $branded = $this->get('/byra/'.self::PREFIX.'winwin/'.self::PREFIX.'a')->assertOk();

        // Samma innehåll...
        foreach (['Fakturering', 'Skicka fakturor', 'Vad den gör', 'Fördel för a', 'Förklaring av a'] as $text) {
            $original->assertSee($text);
            $branded->assertSee($text);
        }

        // ...men med byråns profil.
        $branded->assertSee('is-branded', false)
            ->assertSee('--brand: #123456; --brand-ink: #ffffff;', false)
            ->assertSee('Win Win')
            ->assertSee('Prata med oss')
            ->assertSee('href="https://winwin.example/kontakt"', false)
            ->assertSee('href="/byra/'.self::PREFIX.'winwin"', false);

        // Och originalet påverkas inte.
        $original->assertDontSee('--brand: #123456', false)->assertDontSee('Prata med oss');
    }

    public function test_a_feature_the_agency_has_not_chosen_is_not_available_under_the_agency(): void
    {
        $chosen = $this->feature('a');
        $this->feature('b');

        $this->agency('winwin', ['features' => [$chosen->id()]]);

        $this->get('/byra/'.self::PREFIX.'winwin/'.self::PREFIX.'a')->assertOk();
        $this->get('/byra/'.self::PREFIX.'winwin/'.self::PREFIX.'b')->assertNotFound();
        // ...men den finns kvar under För företagare.
        $this->get('/for-foretagare/'.self::PREFIX.'b')->assertOk();
    }

    public function test_unpublished_and_unknown_agencies_are_not_found(): void
    {
        $this->feature('a');
        $this->agency('dold', published: false);

        $this->get('/byra/'.self::PREFIX.'dold')->assertNotFound();
        $this->get('/byra/'.self::PREFIX.'dold/'.self::PREFIX.'a')->assertNotFound();
        $this->get('/byra/finns-inte')->assertNotFound();
        $this->get('/byra/finns-inte/skattekonto')->assertNotFound();
    }

    public function test_the_old_fakturering_addresses_redirect_to_enklare_fakturering(): void
    {
        $this->get('/for-foretagare/fakturering')->assertRedirect('/for-foretagare/enklare-fakturering');
        $this->get('/byra/enora/fakturering')->assertRedirect('/byra/enora/enklare-fakturering');
        $this->get('/for-foretagare/banksaldo-i-mobilappen')->assertRedirect('/for-foretagare/oqtoappen');
        $this->get('/byra/enora/banksaldo-i-mobilappen')->assertRedirect('/byra/enora/oqtoappen');
        $this->get('/for-foretagare/attestera-faktura-i-appen')->assertRedirect('/for-foretagare/oqtoappen#demo-2');
        $this->get('/for-foretagare/signera-betalning-i-appen')->assertRedirect('/for-foretagare/oqtoappen#demo-3');
        $this->get('/byra/enora/signera-betalning-i-appen')->assertRedirect('/byra/enora/oqtoappen#demo-3');
    }

    public function test_everything_under_byra_is_hidden_from_search_engines(): void
    {
        $feature = $this->feature('a');
        $this->agency('winwin', ['features' => [$feature->id()]]);

        $urls = [
            '/byra/'.self::PREFIX.'winwin',
            '/byra/'.self::PREFIX.'winwin/'.self::PREFIX.'a',
        ];

        foreach ($urls as $url) {
            $response = $this->get($url)->assertOk();

            $response->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
            $response->assertSee('<meta name="robots" content="noindex, nofollow, noarchive">', false);
        }

        // Även sidor som inte finns under /byra får headern.
        $this->get('/byra/finns-inte')->assertNotFound()->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $this->get('/byra/finns-inte/nagot')->assertNotFound()->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');

        // Och byråerna listas inte i robots.txt (som är publik).
        $robots = public_path('robots.txt');

        if (is_file($robots)) {
            $this->assertStringNotContainsString('byra', file_get_contents($robots));
        }
    }

    public function test_the_cta_falls_back_to_email(): void
    {
        $this->feature('a');

        $this->agency('mejl', ['contact_email' => 'hej@byran.example']);
        $this->agency('utan');

        $this->get('/byra/'.self::PREFIX.'mejl')
            ->assertSee('href="mailto:hej@byran.example"', false)
            ->assertSee('Kontakta oss');

        $this->get('/byra/'.self::PREFIX.'utan')->assertDontSee('Kontakta oss');
    }

    public function test_agency_pages_are_headless_without_the_oqto_menu_and_footer(): void
    {
        $feature = $this->feature('a');
        $this->agency('winwin', ['title' => 'Win Win', 'features' => [$feature->id()]]);

        foreach (['/byra/'.self::PREFIX.'winwin', '/byra/'.self::PREFIX.'winwin/'.self::PREFIX.'a'] as $url) {
            $response = $this->get($url)->assertOk();

            // Ingen Oqto-meny, logga eller sidfot...
            $response->assertDontSee('navbar-wrapper', false)
                ->assertDontSee('/images/logos/oqto-logo.svg', false)
                ->assertDontSee('site-footer', false)
                ->assertDontSee('menu-toggle', false);

            // ...bara byråns profil och innehållet.
            $response->assertSee('is-headless', false)
                ->assertSee('foretagare-agency-strip', false)
                ->assertDontSee('Din byrå')
                ->assertSee('Win Win')
                // Liten sidfot med länk till oqto.se i stället för Oqtos egen.
                ->assertSee('foretagare-powered', false)
                ->assertSee('Drivs av')
                ->assertSee('href="https://oqto.se"', false);
        }

        // Fliktiteln nämner byrån men också Oqto.
        $this->get('/byra/'.self::PREFIX.'winwin')->assertSee('– Win Win · Oqto', false);

        // Oqtos egna sidor har fortfarande meny och sidfot, och inget byråfält.
        $this->get('/for-foretagare/'.self::PREFIX.'a')
            ->assertSee('navbar-wrapper', false)
            ->assertSee('site-footer', false)
            ->assertDontSee('foretagare-powered', false)
            ->assertDontSee('foretagare-agency-strip', false)
            ->assertDontSee('is-headless', false);
    }

    public function test_brand_colors_get_a_readable_text_color_and_bad_values_are_replaced(): void
    {
        $catalog = app(FeatureCatalog::class);

        $this->assertSame('--brand: #ffe14d; --brand-ink: #1a1715;', $catalog->brandStyle('#ffe14d'));
        $this->assertSame('--brand: #112244; --brand-ink: #ffffff;', $catalog->brandStyle('#124'));
        $this->assertSame('--brand: #ff6319; --brand-ink: #1a1715;', $catalog->brandStyle(null));

        // Allt som inte är en hexfärg ersätts, så inget annat hamnar i style-attributet.
        foreach (['red; background:url(x)', '#12345', '"><script>', 'expression(1)', ['#fff']] as $bad) {
            $this->assertSame($catalog->brandStyle(null), $catalog->brandStyle($bad));
        }
    }

    public function test_move_to_oqto_page_talks_generally_and_has_both_demos(): void
    {
        $entry = Entry::query()->where('collection', FeatureCatalog::FEATURES)->where('slug', 'flytta-till-oqto')->first();

        $this->assertNotNull($entry, 'Funktionen "Flytta till Oqto" saknas.');

        // Funktionssidan pratar om "ditt befintliga ekonomisystem", inte om exakta system.
        $text = json_encode($entry->data()->all(), JSON_UNESCAPED_UNICODE);

        $this->assertStringNotContainsString('Fortnox', $text);
        $this->assertStringNotContainsString('Spiris', $text);
        $this->assertEmpty($entry->get('benefits'), 'Sidan ska inte ha rutorna "Vad den gör".');
        $this->assertSame(['migration', 'migration-check'], array_column($entry->get('demos'), 'type'));

        $this->get($entry->url())
            ->assertOk()
            ->assertSee('data-demo="migration"', false)
            ->assertSee('data-demo="migration-check"', false)
            ->assertDontSee('Vad den gör', false);

        foreach (['migration', 'migration-check'] as $demo) {
            $source = file_get_contents(resource_path("js/demos/{$demo}.js"));

            $this->assertStringNotContainsString('Fortnox', $source);
            $this->assertStringNotContainsString('Spiris', $source);
        }
    }

    public function test_wizard_locks_the_next_step_until_the_demo_is_done(): void
    {
        $wizard = file_get_contents(resource_path('js/demos/wizard.js'));
        $demo = file_get_contents(resource_path('js/demos/migration.js'));

        // Guiden lyssnar på demots besked, och demot låser, släpper och ber om att få gå vidare.
        $this->assertStringContainsString("'dm:gate'", $wizard);
        $this->assertStringContainsString("'dm:next'", $wizard);
        $this->assertStringContainsString("setGate('pending')", $demo);
        $this->assertStringContainsString("setGate('done')", $demo);
        $this->assertStringContainsString('data-act="next"', $demo);
    }

    public function test_an_agency_can_choose_heading_and_body_fonts(): void
    {
        $feature = $this->feature('a');
        $this->agency('typ', [
            'title' => 'Typ',
            'features' => [$feature->id()],
            'heading_font' => 'source-serif-4',
            'body_font' => 'inter',
        ]);

        $catalog = app(FeatureCatalog::class);

        $style = $catalog->brandStyle('#123456', 'source-serif-4', 'inter');

        $this->assertStringContainsString("--brand-font-heading: 'Source Serif 4', serif;", $style);
        $this->assertStringContainsString("--brand-font-body: 'Inter', sans-serif;", $style);
        // Serifer får en mindre tät bokstavsföljd i rubrikerna än sans serif.
        $this->assertStringContainsString('--brand-heading-tracking: -0.015em;', $style);
        $this->assertStringContainsString('--brand-heading-tracking: -0.03em;', $catalog->brandStyle('#123456', 'manrope'));

        // Bara de valda typsnitten laddas, i en enda stilmall.
        $this->assertSame(
            'https://fonts.googleapis.com/css2?family=Source+Serif+4:wght@400;500;600;700&family=Inter:wght@400;500;600;700&display=swap',
            $catalog->fontStylesheet('source-serif-4', 'inter')
        );
        $this->assertSame('https://fonts.googleapis.com/css2?family=Roboto:wght@400;500;700&display=swap', $catalog->fontStylesheet('roboto', 'roboto'));

        foreach (['/byra/'.self::PREFIX.'typ', '/byra/'.self::PREFIX.'typ/'.self::PREFIX.'a'] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertSee('family=Source+Serif+4', false)
                ->assertSee("--brand-font-body: 'Inter', sans-serif;", false)
                ->assertSee('has-heading-font', false);
        }
    }

    public function test_unknown_fonts_are_ignored_and_no_choice_loads_nothing(): void
    {
        $catalog = app(FeatureCatalog::class);

        // Allt utom de fem typsnitten ersätts av Oqtos eget, så att inget annat kan hamna i CSS eller adressen.
        $style = $catalog->brandStyle('#123456', "x'; } body { display:none", '<script>');

        $this->assertStringNotContainsString('--brand-font', $style);
        $this->assertNull($catalog->fontStylesheet('nope', null, ''));

        $feature = $this->feature('a');
        $this->agency('utanval', ['title' => 'Utan val', 'features' => [$feature->id()]]);

        $this->get('/byra/'.self::PREFIX.'utanval')
            ->assertOk()
            ->assertDontSee('fonts.googleapis.com/css2?family', false)
            ->assertDontSee('has-heading-font', false);

        // Oqtos egna sidor laddar inga extra typsnitt.
        $this->get('/for-foretagare/'.self::PREFIX.'a')->assertDontSee('fonts.googleapis.com/css2?family', false);

        // Blueprinten erbjuder exakt de fem.
        $options = array_keys(\Statamic\Facades\Blueprint::find('collections/agencies/agency')->fields()->get('heading_font')->get('options'));
        $this->assertSame(array_keys(FeatureCatalog::FONTS), $options);
    }

    public function test_the_top_bar_can_be_turned_off_per_agency(): void
    {
        $feature = $this->feature('a');

        // Utan val (äldre byråer saknar fältet) visas listan.
        $this->agency('med', ['title' => 'Med lista', 'features' => [$feature->id()]]);
        $this->agency('utan', ['title' => 'Utan lista', 'features' => [$feature->id()], 'show_topbar' => false]);

        foreach (['', '/'.self::PREFIX.'a'] as $suffix) {
            $this->get('/byra/'.self::PREFIX.'med'.$suffix)
                ->assertOk()
                ->assertSee('foretagare-agency-strip', false)
                ->assertDontSee('no-topbar', false);

            $this->get('/byra/'.self::PREFIX.'utan'.$suffix)
                ->assertOk()
                ->assertDontSee('foretagare-agency-strip', false)
                ->assertDontSee('Kontakta oss')
                ->assertSee('no-topbar', false);
        }

        $this->assertSame('toggle', \Statamic\Facades\Blueprint::find('collections/agencies/agency')->fields()->get('show_topbar')->type());
    }

    public function test_only_agencies_with_embedding_turned_on_can_be_shown_in_an_iframe(): void
    {
        $feature = $this->feature('a');

        $this->agency('tillat', ['features' => [$feature->id()], 'allow_embed' => true]);
        $this->agency('stangd', ['features' => [$feature->id()], 'allow_embed' => false]);
        $this->agency('utanval', ['features' => [$feature->id()]]);

        // Påslagen: startsidan och funktionssidorna får visas var som helst.
        foreach (['', '/'.self::PREFIX.'a'] as $suffix) {
            $response = $this->get('/byra/'.self::PREFIX.'tillat'.$suffix)->assertOk();

            $this->assertNull($response->headers->get('X-Frame-Options'));
            $this->assertSame('frame-ancestors *', $response->headers->get('Content-Security-Policy'));
        }

        // Avstängd, eller utan val (äldre byråer): bara oqto.se självt.
        foreach (['stangd', 'utanval'] as $slug) {
            foreach (['', '/'.self::PREFIX.'a'] as $suffix) {
                $response = $this->get('/byra/'.self::PREFIX.$slug.$suffix)->assertOk();

                $this->assertSame('SAMEORIGIN', $response->headers->get('X-Frame-Options'));
                $this->assertSame("frame-ancestors 'self'", $response->headers->get('Content-Security-Policy'));
            }
        }

        // Övriga sidor påverkas inte av att en byrå tillåter inbäddning.
        foreach (['/', '/for-foretagare', '/for-foretagare/'.self::PREFIX.'a', '/byra/finns-inte'] as $path) {
            $response = $this->get($path);

            $this->assertSame('SAMEORIGIN', $response->headers->get('X-Frame-Options'), $path);
            $this->assertSame("frame-ancestors 'self'", $response->headers->get('Content-Security-Policy'), $path);
        }

        // Ett publicerat val räcker inte: en opublicerad byrå är inte inbäddningsbar.
        $this->agency('utkast', ['allow_embed' => true], published: false);
        $this->assertSame('SAMEORIGIN', $this->get('/byra/'.self::PREFIX.'utkast')->headers->get('X-Frame-Options'));

        $field = \Statamic\Facades\Blueprint::find('collections/agencies/agency')->fields()->get('allow_embed');
        $this->assertSame('toggle', $field->type());
        $this->assertFalse($field->get('default'));
    }

    public function test_an_agency_can_limit_embedding_to_its_own_sites(): void
    {
        $feature = $this->feature('a');

        $this->agency('begransad', [
            'features' => [$feature->id()],
            'allow_embed' => true,
            'embed_domains' => ['digim.se', 'https://www.Exempel.se/kontakt?x=1', '*.firma.se', 'localhost:8010'],
        ]);

        foreach (['', '/'.self::PREFIX.'a'] as $suffix) {
            $response = $this->get('/byra/'.self::PREFIX.'begransad'.$suffix)->assertOk();

            $this->assertNull($response->headers->get('X-Frame-Options'));
            $this->assertSame(
                "frame-ancestors 'self' https://digim.se https://www.digim.se https://exempel.se https://www.exempel.se"
                .' https://*.firma.se https://firma.se http://localhost:8010',
                $response->headers->get('Content-Security-Policy')
            );
        }

        // Fältet följer med byråns data och finns i blueprinten.
        $field = \Statamic\Facades\Blueprint::find('collections/agencies/agency')->fields()->get('embed_domains');
        $this->assertSame('list', $field->type());
    }

    public function test_embed_domains_can_never_add_anything_but_addresses_to_the_header(): void
    {
        $catalog = app(FeatureCatalog::class);

        $agency = $this->agency('rensas', ['allow_embed' => true, 'embed_domains' => [
            "evil.com 'unsafe-inline'",
            'a.se; script-src *',
            '*',
            'https://',
            '',
            '   ',
            'ex ample.se',
            'ok.se, annan.se',
            '-bad-.se',
            'ftp://nej.se',
            'javascript:alert(1)',
            123,
            null,
            'Bra.SE',
            'bra.se',
            'https://bra.se/sida',
        ]]);

        $this->assertSame(['https://bra.se', 'https://www.bra.se'], $catalog->embedSources($agency));

        $response = $this->get('/byra/'.self::PREFIX.'rensas')->assertOk();
        $this->assertSame("frame-ancestors 'self' https://bra.se https://www.bra.se", $response->headers->get('Content-Security-Policy'));

        // Tom lista (eller bara ogiltiga värden) betyder ingen begränsning.
        $this->agency('tom', ['allow_embed' => true, 'embed_domains' => []]);
        $this->assertSame('frame-ancestors *', $this->get('/byra/'.self::PREFIX.'tom')->headers->get('Content-Security-Policy'));

        $this->agency('bara-fel', ['allow_embed' => true, 'embed_domains' => ['*', 'x y']]);
        $this->assertSame('frame-ancestors *', $this->get('/byra/'.self::PREFIX.'bara-fel')->headers->get('Content-Security-Policy'));

        // Utan "Tillåt inbäddning" hjälper inga domäner: bara oqto.se.
        $this->agency('av', ['allow_embed' => false, 'embed_domains' => ['bra.se']]);
        $response = $this->get('/byra/'.self::PREFIX.'av')->assertOk();
        $this->assertSame('SAMEORIGIN', $response->headers->get('X-Frame-Options'));
        $this->assertSame("frame-ancestors 'self'", $response->headers->get('Content-Security-Policy'));
    }

    public function test_each_agency_gets_a_ready_made_embed_code_with_its_own_address(): void
    {
        $agency = $this->agency('kodad', ['allow_embed' => true]);

        // Beräknade värden ligger i values() (det kontrollpanelens formulär läser), inte i get().
        $code = (string) $agency->values()->get('embed_code');

        $this->assertStringContainsString('src="https://oqto.se/byra/'.self::PREFIX.'kodad"', $code);
        $this->assertStringContainsString('allow="fullscreen"', $code);
        $this->assertStringContainsString("e.origin !== 'https://oqto.se'", $code);
        $this->assertStringContainsString('oqto:embed-height', $code);
        $this->assertStringNotContainsString('{$', $code);

        // Koden räknas fram och sparas aldrig i byråns fil.
        $this->assertFalse($agency->data()->has('embed_code'));
        $this->assertStringNotContainsString('embed_code', file_get_contents($agency->path()));

        // Nya byråer utan adress än, och ovanliga tecken, ger aldrig en trasig kod.
        $catalog = app(FeatureCatalog::class);
        $this->assertStringContainsString('/byra/byraens-adress"', $catalog->embedCode(null));
        $this->assertStringContainsString('/byra/byraens-adress"', $catalog->embedCode('  '));
        $this->assertStringContainsString('/byra/a%22%20b"', $catalog->embedCode('a" b'));

        // I formuläret är den skrivskyddad och bara synlig när inbäddning är på.
        $field = \Statamic\Facades\Blueprint::find('collections/agencies/agency')->fields()->get('embed_code');
        $this->assertSame('code', $field->type());
        $this->assertSame('computed', $field->visibility());
        $this->assertSame(['allow_embed' => 'equals true'], $field->get('if'));
    }

    public function test_agency_pages_hide_the_top_bar_when_embedded_but_keep_powered_by(): void
    {
        $feature = $this->feature('a');

        $this->agency('tillat', ['features' => [$feature->id()], 'allow_embed' => true]);

        foreach (['', '/'.self::PREFIX.'a'] as $suffix) {
            $this->get('/byra/'.self::PREFIX.'tillat'.$suffix)
                ->assertOk()
                // Skriptet som markerar att sidan ligger i en ram och skickar höjden.
                ->assertSee("classList.add('is-embedded')", false)
                ->assertSee('oqto:embed-height', false)
                // Ankarlänkar och sidbyten ber värdsidan scrolla (ramen är lika hög som innehållet).
                ->assertSee('oqto:scroll-to', false)
                // Topplisten finns i sidan men döljs av CSS när den är inbäddad; "Drivs av Oqto" är kvar.
                ->assertSee('Drivs av')
                ->assertSee('foretagare-powered-link', false);
        }

        // Oqtos egna sidor har inget inbäddningsskript.
        $this->get('/for-foretagare/'.self::PREFIX.'a')
            ->assertDontSee('oqto:embed-height', false)
            ->assertDontSee('oqto:scroll-to', false);

        $css = file_get_contents(resource_path('css/foretagare/foretagare.css'));
        $this->assertStringContainsString('.is-embedded .foretagare-agency-strip', $css);

        // Cookiebannern (och knappen för att ändra val) döljs i ramen.
        $this->assertStringContainsString('.is-embedded cookie-consent-banner', $css);
        $this->assertStringContainsString('.is-embedded cookie-consent-button', $css);
    }
}
