<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\SecurityCatalog;
use App\Support\FrontendAsset;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WorkspaceAssetVersionTest extends TestCase
{
    use DatabaseTransactions;

    public function test_rendered_sap_shared_and_module_styles_are_content_versioned(): void
    {
        Http::preventStrayRequests();
        app(SecurityCatalog::class)->install();
        $user = User::factory()->create(['name' => 'Synthetic Asset QA']);
        $user->roles()->attach(Role::where('code', 'system_admin')->sole());
        $response = $this->actingAs($user)->get('/workspace/sap?tab=Sync%20Periode')->assertOk();
        $dom = new DOMDocument;
        $before = libxml_use_internal_errors(true);
        $dom->loadHTML($response->getContent());
        libxml_clear_errors();
        libxml_use_internal_errors($before);
        $links = (new DOMXPath($dom))->query('//link[@rel="stylesheet"]');
        $this->assertGreaterThan(8, $links->length);
        foreach ($links as $link) {
            $this->assertMatchesRegularExpression('/[?&]v=[a-f0-9]{16}$/', $link->getAttribute('href'));
        }
        foreach (['css/premium.css', 'css/control-v3.css', 'css/sap-v3.css', 'css/operations-v3.css'] as $path) {
            $response->assertSee(FrontendAsset::url($path));
        }
        $response->assertSee('data-runtime-processes', false);
        Http::assertNothingSent();
    }
}
