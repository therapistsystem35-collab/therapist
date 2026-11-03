<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;

beforeEach(function (): void {
    Cache::flush();
    config(['app.url' => 'https://theralink.test']);
});

it('exposes entity-aligned schema and visible faqs on home and about', function (): void {
    $home = $this->get('/en/home')->assertOk();
    $homeHtml = $home->getContent();

    expect($homeHtml)
        ->toContain('id="faq"')
        ->toContain(__('marketing.home.faq_1_question'))
        ->toContain(__('marketing.home.faq_7_question'))
        ->toContain(__('site.entity.one_line'));

    preg_match_all('#<script type="application/ld\+json"[^>]*>(.*?)</script>#s', $homeHtml, $homeMatches);
    $homeSchemas = collect($homeMatches[1])->map(fn (string $json) => json_decode($json, true, 512, JSON_THROW_ON_ERROR));
    expect($homeSchemas->pluck('@type')->all())
        ->toContain('SoftwareApplication', 'WebSite', 'FAQPage', 'Organization');
    $organization = $homeSchemas->firstWhere('@type', 'Organization');
    expect($organization['sameAs'] ?? [])
        ->toContain('https://www.instagram.com/theralink.lb', 'https://www.facebook.com/theralink.lb');
    $faq = $homeSchemas->firstWhere('@type', 'FAQPage');
    expect($faq['mainEntity'])->toHaveCount(7)
        ->and(collect($faq['mainEntity'])->pluck('name')->all())
        ->toContain(__('marketing.home.faq_1_question'), __('marketing.home.faq_7_question'));

    $aboutHtml = $this->get('/en/about')->assertOk()->getContent();
    preg_match_all('#<script type="application/ld\+json"[^>]*>(.*?)</script>#s', $aboutHtml, $aboutMatches);
    $aboutSchemas = collect($aboutMatches[1])->map(fn (string $json) => json_decode($json, true, 512, JSON_THROW_ON_ERROR));
    expect($aboutHtml)
        ->toContain('id="faq"')
        ->toContain(__('marketing.about.faq_1_question'))
        ->toContain(__('marketing.about.faq_4_question'))
        ->and($aboutSchemas->pluck('@type')->all())->toContain('FAQPage');
});

it('shows policies last-updated and keeps llms entity facts aligned', function (): void {
    $policies = $this->get('/en/policies')->assertOk()->getContent();
    expect($policies)
        ->toContain(__('marketing.policies.last_updated_label'))
        ->toContain(__('marketing.policies.last_updated_date'));

    $llms = $this->get('/llms.txt')->assertOk()->getContent();
    expect($llms)
        ->toContain(trans('site.entity.one_line', [], 'en'))
        ->toContain('## Entity facts')
        ->toContain('/en/home')
        ->toContain('/en/blog');
});

it('includes the blog index in the sitemap for english', function (): void {
    $sitemap = $this->get('/sitemap.xml')->assertOk()->getContent();
    expect($sitemap)->toContain('https://theralink.test/en/blog');
});
