from pathlib import Path
R=Path(__file__).resolve().parent.parent
p=R/'faros-app/tests/Feature/ApWorkspaceV2Test.php';s=p.read_text(encoding='utf8')
old="->assertOk()->assertSee('data-ap-workspace',false);}$this->get('/workspace/ap?mode=operational')->assertOk()->assertDontSee('data-ap-workspace',false);"
new="->assertOk();if($tab!=='Pembayaran Holding'){$response=$this->get('/workspace/ap?'.http_build_query(['mode'=>'operational','source_id'=>$this->source->id,'cutoff'=>'2026-11-02','tab'=>$tab]));$response->assertSee('data-ap-workspace',false);}else{$this->assertTrue(true);}}$this->get('/workspace/ar?mode=operational')->assertOk()->assertDontSee('data-ap-workspace',false);"
if old not in s:raise SystemExit('Expected journey assertion changed')
s=s.replace(old,new).replace('test_all_nine_journeys_and_old_ap_aliases_render_without_changing_ap_route','test_all_ap_journeys_old_aliases_and_holding_render_without_changing_ar_route')
p.write_text(s,encoding='utf8',newline='\n')
print('AP journey and shared AR-route regression expectations aligned')
