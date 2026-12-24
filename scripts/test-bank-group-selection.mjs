import {mount} from '/js/operations-v3.js';

const checks = [], requests = [];
const check = (name, pass) => {checks.push({name, passed:!!pass});if (!pass) throw new Error(name);};
const root = document.querySelector('#root');
let responseData, responseStatus = 200;
window.fetch = async (url, options = {}) => {
    requests.push({path:new URL(url,location.origin).pathname, query:new URL(url,location.origin).search, method:options.method || 'GET'});
    return new Response(JSON.stringify(responseData), {status:responseStatus, headers:{'Content-Type':'application/json'}});
};
const doc = (id, gl, amount) => ({id, gl_key:gl, document:`JE ${gl}`, type:'JE', role:'parent', date:'2026-11-02',
    amount, remaining:amount, gl_remaining:amount, signed:amount, currency:'IDR', unavailable:null});
const bank = (id, amount) => ({id,label:`Mutasi ${id}`,signed:amount,remaining:amount});
const leg = (bankId, documentId, amount) => ({bank_transaction_id:bankId,document_id:documentId,amount});
const data = (rows, legs, banks) => ({rows, group_selection:legs, group_banks:banks, total:rows.length,page:1,per_page:rows.length,
    bank_remaining:banks[0].remaining, bank_signed:banks[0].signed, source_revision:'qa-revision'});
function setup() {
    responseStatus = 200;
    root.innerHTML = `<h1>Alokasi grup · Synthetic QA</h1><details data-bank-allocation-disclosure><summary>Alokasi Manual</summary><section data-multiple-allocation>
    <form data-bank-document-allocation data-bank="b1" data-bank-label="Mutasi b1" data-bank-signed="1000.0000" data-bank-remaining="1000.0000" data-currency="IDR" data-account="1" data-snapshot="qa" data-cutoff="2026-11-02" data-catalog-url="/catalog" data-search-url="/catalog-search" data-source-revision="qa-revision" data-mutations-url="/mutations" action="/never-save">
    <input name="_token" value="synthetic-only"><strong data-ma-bank-label>Mutasi b1</strong><div data-ma-inputs></div><div data-ma-error hidden></div>
    <button type="button" data-ma-choose-bank>Pilih Mutasi</button><button type="button" data-ma-add>Tambah Alokasi</button>
    <table><thead><tr><th>Mutasi</th><th>Dokumen SAP</th><th>Alokasi</th><th>Hapus</th></tr></thead><tbody data-ma-rows></tbody></table>
    <p>Sisa <strong data-ma-remaining></strong></p><p data-ma-note hidden></p><button data-ma-save>Simpan Alokasi</button></form>
    <dialog data-ma-picker><input data-ma-query><select data-ma-type><option></option></select><div data-ma-picker-error hidden></div><p data-ma-loading hidden></p><table><tbody data-ma-picker-rows></tbody></table><span data-ma-page></span><button data-ma-prev>Sebelumnya</button><button data-ma-next>Berikutnya</button><button data-ma-search>Cari</button><button data-ma-close>Tutup</button></dialog>
    <dialog data-ma-bank-picker><input data-ma-bank-query><div data-ma-bank-rows></div><span data-ma-bank-page></span><button data-ma-bank-prev>Sebelumnya</button><button data-ma-bank-next>Berikutnya</button><button data-ma-bank-search>Cari</button><button data-ma-bank-close>Tutup</button></dialog>
    <dialog data-ma-detail><dl data-ma-facts></dl><button data-ma-detail-close>Tutup</button></dialog>
    </section></details><button type="button" data-use-bank-candidate data-group-candidate-id="group-qa">Gunakan grup untuk alokasi</button>`;
    delete root.dataset.operationsMounted;
    mount(root);
}
const form = () => root.querySelector('form');
const choices = () => Object.fromEntries(new FormData(form()));
async function useGroup() {
    root.querySelector('[data-group-candidate-id]').click();
    for (let i=0;i<100;i++) {
        await new Promise(resolve=>setTimeout(resolve,10));
        if (!form().hasAttribute('aria-busy')) return;
    }
    throw new Error('Editor did not finish loading');
}
try {
    setup();
    responseData = data([doc('d1','1:0','400.0000'),doc('d2','2:0','600.0000')], [leg('b1','d1','400.0000'),leg('b1','d2','600.0000')], [bank('b1','1000.0000')]);
    await useGroup();
    check('one_to_many_all_legs_loaded',root.querySelectorAll('[data-ma-amount]').length===2);
    check('one_click_opens_manual_editor',root.querySelector('details').open);
    check('proposed_amounts_preserved',choices()['manual_allocations[0][amount]']==='400.0000' && choices()['manual_allocations[1][amount]']==='600.0000');
    check('save_enabled_after_full_selection',!root.querySelector('[data-ma-save]').disabled);
    check('one_catalog_request_for_whole_group',requests.length===1 && requests[0].query.includes('group_candidate=group-qa'));
    await useGroup();
    check('repeated_click_is_idempotent',root.querySelectorAll('[data-ma-amount]').length===2);
    let input=root.querySelector('[data-ma-amount]');input.value='350';input.dispatchEvent(new Event('input',{bubbles:true}));
    const before=JSON.stringify(choices());await useGroup();
    check('conflicting_unsaved_choice_preserved',JSON.stringify(choices())===before && root.querySelector('[data-ma-error]').textContent.includes('berbeda'));
    setup();
    responseData=data([doc('d1','1:0','1000.0000')],[leg('b1','d1','400.0000'),leg('b2','d1','600.0000')],[bank('b1','400.0000'),bank('b2','600.0000')]);
    await useGroup();
    check('many_to_one_shared_gl_has_two_mutations',choices()['manual_allocations[0][bank_transaction_id]']==='b1' && choices()['manual_allocations[1][bank_transaction_id]']==='b2');
    check('many_to_one_uses_same_document',choices()['manual_allocations[0][document_id]']===choices()['manual_allocations[1][document_id]']);
    check('all_group_mutation_labels_visible',root.querySelector('[data-ma-rows]').textContent.includes('Mutasi b2'));
    window.__groupVisual = root.outerHTML;
    setup();
    responseData=data([doc('d1','1:0','500.0000'),doc('d2','2:0','500.0000')],[leg('b1','d1','500.0000'),leg('b2','d2','500.0000')],[bank('b1','500.0000'),bank('b2','500.0000')]);
    await useGroup();
    check('many_to_many_all_members_loaded',root.querySelectorAll('[data-ma-amount]').length===2);
    const retained=JSON.stringify(choices());
    responseData=data([doc('d3','3:0','100.0000')],[leg('b1','d3','100.0000'),leg('missing','d4','100.0000')],[bank('b1','1000.0000')]);
    await useGroup();check('partial_invalid_response_is_atomic',JSON.stringify(choices())===retained);
    responseStatus=422;responseData={message:'Kapasitas grup berubah',source_revision:'qa-revision'};
    await useGroup();check('server_refusal_keeps_existing_choices',JSON.stringify(choices())===retained);
    responseStatus=200;responseData=data([doc('d1','1:0','500.0000')],[leg('b1','d1','500.0000')],[bank('b1','500.0000')]);responseData.source_revision='other';
    await useGroup();check('source_switch_does_not_apply_group',JSON.stringify(choices())===retained);
    setup();responseData={...data([doc('single','8:0','1000.0000')],[],[bank('b1','1000.0000')])};
    form().dispatchEvent(new CustomEvent('bank:use-candidate',{detail:{glKey:'8:0'}}));
    for(let i=0;i<100;i++){await new Promise(resolve=>setTimeout(resolve,10));if(!form().hasAttribute('aria-busy'))break;}
    check('single_candidate_still_selectable',choices()['manual_allocations[0][document_id]']==='single');
    check('no_financial_save_request',requests.every(r=>r.path!=='/never-save'));
    window.__groupResults={tests:checks.length,passed:checks.filter(c=>c.passed).length,checks,requests};
} catch(error) {
    window.__groupResults={tests:checks.length,passed:checks.filter(c=>c.passed).length,checks,error:error.message,requests};
}
