<?php

namespace Tests\Feature;

use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class SidebarRenderStabilityTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    public function test_workspace_geometry_and_saved_state_are_ready_before_sidebar_markup(): void
    {
        $this->financeFixture();
        config(['v2.ar_workspace' => true, 'v2.ap_workspace' => true, 'performance.prepared_workspaces' => false]);
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'faros'])->assertRedirect();

        foreach (['dashboard', 'statements', 'bank', 'ar', 'ap'] as $module) {
            $url = $module === 'dashboard' ? '/dashboard' : '/workspace/'.$module;
            $response = $this->get($url)->assertOk();
            $html = $response->getContent();
            $dom = new DOMDocument;
            $dom->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
            $xpath = new DOMXPath($dom);
            $this->assertSame(1, $xpath->query('//head/link[contains(@href, "/css/workspace-geometry.css")]')->length);
            $this->assertSame(0, $xpath->query('//body//link[contains(@href, "/css/workspace-geometry.css")]')->length);
            $this->assertSame(1, $xpath->query('//*[@id="premium-shell"]/script[@data-sidebar-state]')->length);
            $this->assertLessThan(strpos($html, 'id="v3-sidebar"'), strpos($html, 'data-sidebar-state'));
            $this->assertSame(1, $xpath->query('//*[@data-v3-sidebar-toggle and @aria-controls="v3-sidebar"]')->length);
            if ($directory = getenv('FAROS_SIDEBAR_VISUAL_DIR')) {
                file_put_contents($directory.'/'.$module.'.html', $html);
            }
        }
    }
}
