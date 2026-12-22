<?php

namespace App\Mcp\Tools;

use App\Settings\ContactSettings;
use App\Support\Seo\Seo;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Get store name, description, homepage, and public contact details.')]
#[IsReadOnly]
class GetStoreInfoTool extends Tool
{
    public function handle(Request $request): Response
    {
        $contact = app(ContactSettings::class);

        return Response::json([
            'name' => Seo::siteName(),
            'description' => Seo::home()->description,
            'url' => route('home'),
            'contact' => [
                'phone' => $contact->phone,
                'mobile' => $contact->mobile,
                'email' => $contact->email,
                'address' => $contact->address,
            ],
            'search_url' => route('search.index').'?q=',
            'llms_txt' => url('/llms.txt'),
        ]);
    }
}
