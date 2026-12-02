<?php

namespace App\Support;

use Illuminate\Http\Request;

final class PublicWebsiteSeo
{
    private const PAGES = [
        '/' => ['Connected healthcare', 'Explore Care360 healthcare services, professionals, training and recruitment.'],
        '/patient' => ['Care360 Patient', 'Find healthcare professionals and facilities and access your patient account.'],
        '/plus' => ['Care360 Plus', 'Explore professional registration and healthcare career resources.'],
        '/workforce' => ['Care360 Workforce', 'Explore recruitment pathways for healthcare professionals and organizations.'],
        '/trains' => ['Care360 Trains', 'Explore published healthcare and mental health training courses.'],
        '/hospitals' => ['Hospital directory', 'Browse reviewed hospital listings in FCT, Nasarawa and Plateau.'],
        '/show-doctors' => ['Find doctors', 'Explore available doctors and appointment options.'],
        '/all-pharmacies' => ['Pharmacy directory', 'Explore pharmacy services and available products.'],
        '/all-labs' => ['Diagnostic services', 'Explore laboratory listings and available diagnostic services.'],
        '/about-us' => ['About Care360', 'Learn about the Care360 healthcare platform.'],
        '/privacy-policy' => ['Privacy policy', 'Read the Care360 website privacy policy.'],
        '/our_blogs' => ['Health articles', 'Explore published healthcare articles.'],
    ];

    public static function origin(): ?string
    {
        $url = rtrim((string) config('app.url'), '/');
        $parts = parse_url($url);
        if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https') return null;
        $host = strtolower($parts['host'] ?? '');
        if ($host !== 'care360apps.com' && !str_ends_with($host, '.care360apps.com')) return null;
        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || (isset($parts['port']) && $parts['port'] !== 443) || !empty($parts['path'])) return null;
        return 'https://'.$host;
    }

    public static function pages(): array
    {
        return array_keys(self::PAGES);
    }

    public static function metadata(Request $request): ?array
    {
        $origin = self::origin();
        $path = '/'.trim($request->path(), '/');
        if (!app()->environment('production') || !$origin || strtolower($request->getHost()) !== parse_url($origin, PHP_URL_HOST)
            || !$request->isSecure() || !in_array($request->method(), ['GET','HEAD'], true)
            || $request->getQueryString() !== null || $request->user() || !isset(self::PAGES[$path])) return null;
        return ['title'=>self::PAGES[$path][0], 'description'=>self::PAGES[$path][1], 'canonical'=>$origin.($path === '/' ? '/' : $path)];
    }
}
