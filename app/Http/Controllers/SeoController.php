<?php

namespace App\Http\Controllers;

use App\Support\PublicLocale;
use Illuminate\Http\Response;

class SeoController extends Controller
{
    public function sitemap(): Response
    {
        $urls = [
            ['path' => '/', 'changefreq' => 'weekly', 'priority' => '1.0'],
            ['path' => '/about', 'changefreq' => 'monthly', 'priority' => '0.8'],
            ['path' => '/certifications', 'changefreq' => 'monthly', 'priority' => '0.8'],
            ['path' => '/contact', 'changefreq' => 'monthly', 'priority' => '0.8'],
            ['path' => '/register-request', 'changefreq' => 'monthly', 'priority' => '0.6'],
            ['path' => '/privacy-policy', 'changefreq' => 'yearly', 'priority' => '0.4'],
            ['path' => '/terms-and-conditions', 'changefreq' => 'yearly', 'priority' => '0.4'],
            ['path' => '/sms-opt-in', 'changefreq' => 'yearly', 'priority' => '0.3'],
        ];

        foreach (array_keys(config('public_service_groups')) as $slug) {
            $urls[] = [
                'path' => '/services/'.$slug,
                'changefreq' => 'monthly',
                'priority' => '0.85',
            ];
        }

        foreach (array_keys(config('public_services')) as $slug) {
            $urls[] = [
                'path' => '/services/'.$slug,
                'changefreq' => 'monthly',
                'priority' => $slug === 'scif-rooms-construction' ? '0.9' : '0.8',
            ];
        }

        $lastmod = $this->lastmod();
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">'."\n";

        foreach ($urls as $url) {
            foreach (['en', 'es'] as $locale) {
                $xml .= '    <url>'."\n";
                $xml .= '        <loc>'.e(PublicLocale::url($url['path'], $locale)).'</loc>'."\n";
                $xml .= '        <lastmod>'.e($lastmod).'</lastmod>'."\n";
                $xml .= '        <changefreq>'.e($url['changefreq']).'</changefreq>'."\n";
                $xml .= '        <priority>'.e($url['priority']).'</priority>'."\n";
                $xml .= '        <xhtml:link rel="alternate" hreflang="en" href="'.e(PublicLocale::url($url['path'], 'en')).'"/>'."\n";
                $xml .= '        <xhtml:link rel="alternate" hreflang="es" href="'.e(PublicLocale::url($url['path'], 'es')).'"/>'."\n";
                $xml .= '        <xhtml:link rel="alternate" hreflang="x-default" href="'.e(PublicLocale::url($url['path'], 'en')).'"/>'."\n";
                $xml .= '    </url>'."\n";
            }
        }

        $xml .= '</urlset>'."\n";

        return response($xml, 200)
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    public function robots(): Response
    {
        $lines = [
            'User-agent: *',
            'Allow: /',
            'Disallow: /dashboard',
            'Disallow: /administration',
            'Disallow: /profile',
            'Disallow: /login',
            'Disallow: /register',
            'Disallow: /forgot-password',
            'Disallow: /reset-password',
            'Disallow: /verify-email',
            'Disallow: /confirm-password',
            'Disallow: /notifications',
            'Disallow: /api/webhooks',
            'Disallow: /portal',
            'Disallow: /email',
            'Disallow: /internal-chat',
            'Disallow: /contact-directory',
            'Disallow: /presence',
            'Disallow: /appearance',
            'Disallow: /up',
            '',
            'Sitemap: '.url('/sitemap.xml'),
        ];

        return response(implode("\n", $lines)."\n", 200)
            ->header('Content-Type', 'text/plain; charset=UTF-8');
    }

    private function lastmod(): string
    {
        $latest = 0;

        foreach (['en', 'es'] as $locale) {
            foreach (['home', 'about', 'certifications', 'services', 'common', 'legal'] as $file) {
                $path = resource_path("js/i18n/locales/{$locale}/{$file}.json");
                $latest = max($latest, is_file($path) ? (int) filemtime($path) : 0);
            }
        }

        return gmdate('Y-m-d', $latest > 0 ? $latest : time());
    }
}
