<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Support\PublicWebsiteSeo;
use Illuminate\Http\Request;

final class SitemapController extends Controller
{
    public function index(Request $request)
    {
        $origin = PublicWebsiteSeo::origin();
        abort_unless(app()->environment('production') && $origin && $request->isSecure()
            && strtolower($request->getHost()) === parse_url($origin, PHP_URL_HOST), 404);
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'.'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach (PublicWebsiteSeo::pages() as $path) {
            $xml .= '<url><loc>'.htmlspecialchars($origin.$path, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</loc></url>';
        }
        return response($xml.'</urlset>', 200)->header('Content-Type', 'application/xml; charset=UTF-8');
    }
}
