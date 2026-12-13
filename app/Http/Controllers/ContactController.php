<?php

namespace App\Http\Controllers;

use App\Support\SchemaOrg;
use Illuminate\View\View;

class ContactController extends Controller
{
    public function index(): View
    {
        return view('contact', [
            'metaTitle' => 'İletişim | Telefon ve WhatsApp ile Teklif Alın',
            'metaDescription' => 'Mobilya montajı için bize telefon, WhatsApp veya form üzerinden ulaşın. Hizmet bölgemiz: '.setting('service_area_text').'.',
            'canonical' => route('contact'),
            'jsonLd' => [
                SchemaOrg::localBusiness(),
                SchemaOrg::breadcrumbs([
                    ['name' => 'Ana Sayfa', 'url' => url('/')],
                    ['name' => 'İletişim', 'url' => route('contact')],
                ]),
            ],
        ]);
    }
}
