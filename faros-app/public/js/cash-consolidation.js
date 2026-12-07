// Native GET filters/details only. Financial values are calculated on the server.
export function mount(root=document){
    const page=root.querySelector('[data-cash-consolidation]');
    if(!page||page.dataset.mounted)return;page.dataset.mounted='true';
    page.querySelectorAll('[data-cc-detail-link]').forEach(link=>link.addEventListener('click',event=>{
        const detail=page.querySelector('#cc-accounts-'+CSS.escape(link.dataset.ccDetailLink));
        if(detail){event.preventDefault();detail.open=true;detail.scrollIntoView({block:'start'});detail.querySelector('summary')?.focus({preventScroll:true});}
    }));
    const form=page.querySelector('[data-cc-filters]'),company=form.elements.company,bank=form.elements.bank_account_id;
    company.addEventListener('change',()=>{
        // Reset the dependent account when moving to another company; fetch all
        // accounts of the new company on the next GET, retaining selected cutoff.
        bank.value='';form.requestSubmit();
    });
    form.elements.currency.addEventListener('change',()=>{bank.value='';form.requestSubmit();});
    form.addEventListener('submit',()=>{page.setAttribute('aria-busy','true');const b=form.querySelector('button[type=submit]');b.disabled=true;b.textContent='Memuat…';});
}
mount();
