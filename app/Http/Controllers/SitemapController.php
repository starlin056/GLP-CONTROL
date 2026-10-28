<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;

class SitemapController extends Controller
{
    public function __invoke(): Response
    {
        $urls = [
            ['loc' => route('home'), 'changefreq' => 'weekly', 'priority' => '1.0'],
            ['loc' => route('legal.security'), 'changefreq' => 'monthly', 'priority' => '0.5'],
            ['loc' => route('legal.privacy'), 'changefreq' => 'monthly', 'priority' => '0.5'],
            ['loc' => route('legal.terms'), 'changefreq' => 'monthly', 'priority' => '0.5'],
            ['loc' => route('login'), 'changefreq' => 'monthly', 'priority' => '0.4'],
        ];

        $lastmod = now()->toDateString();
        $body = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $body .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach ($urls as $url) {
            $body .= '  <url>'."\n";
            $body .= '    <loc>'.e($url['loc']).'</loc>'."\n";
            $body .= '    <lastmod>'.$lastmod.'</lastmod>'."\n";
            $body .= '    <changefreq>'.$url['changefreq'].'</changefreq>'."\n";
            $body .= '    <priority>'.$url['priority'].'</priority>'."\n";
            $body .= '  </url>'."\n";
        }
        $body .= '</urlset>';

        return response($body, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
