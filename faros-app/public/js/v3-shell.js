/* Reusable presentation shell for newly authorized V3 pages. Existing Dashboard behavior retained. */
import {mount as mountGlobalSource} from './global-source.js';
export function mountShell(root) {
    mountGlobalSource(root);
    const $=s=>root.querySelector(s), sidebar=$('#v3-sidebar'), trigger=$('[data-v3-sidebar-toggle]');
    function sync(){
        const mobile=matchMedia('(max-width:760px)').matches;
        if(!mobile){root.classList.remove('v3-mobile-open');$('[data-v3-sidebar-scrim]').hidden=true;}
        sidebar.inert=mobile&&!root.classList.contains('v3-mobile-open');
        trigger?.setAttribute('aria-expanded',String(mobile?root.classList.contains('v3-mobile-open'):!root.classList.contains('v3-collapsed')));
    }
    function closeMobile(){root.classList.remove('v3-mobile-open');$('[data-v3-sidebar-scrim]').hidden=true;sync();trigger?.focus();}
    function closeProfile(focus=false){$('#v3-profile-menu').hidden=true;$('[data-v3-profile-toggle]').setAttribute('aria-expanded','false');if(focus)$('[data-v3-profile-toggle]').focus();}
    root.addEventListener('click',event=>{
        const button=event.target.closest('button,a');if(!button)return;
        if(button.matches('[data-v3-profile-toggle]')){const menu=$('#v3-profile-menu');menu.hidden=!menu.hidden;button.setAttribute('aria-expanded',String(!menu.hidden));}
        else if(!button.closest('#v3-profile-menu'))closeProfile();
        if(button.matches('[data-v3-sidebar-toggle]')){
            if(matchMedia('(max-width:760px)').matches){root.classList.toggle('v3-mobile-open');$('[data-v3-sidebar-scrim]').hidden=!root.classList.contains('v3-mobile-open');sync();if(!sidebar.inert)root.querySelector('.v3-nav').focus();}
            else{root.classList.toggle('v3-collapsed');sync();trigger?.setAttribute('aria-label',root.classList.contains('v3-collapsed')?'Perluas navigasi':'Ciutkan navigasi');}
        }
        if(button.matches('[data-v3-sidebar-scrim]'))closeMobile();
        if(button.matches('[data-v3-reference-toggle]')){event.preventDefault();const info=$('#v3-reference-info');info.hidden=!info.hidden;if(!info.hidden)info.scrollIntoView({block:'nearest'});}
        if(button.matches('[data-open-mailbox]')){event.preventDefault();const settings=$('#mailbox-settings');if(settings){settings.open=true;settings.scrollIntoView({block:'start',behavior:'smooth'});settings.querySelector('summary')?.focus();}}
    });
    root.addEventListener('keydown',event=>{if(event.key==='Escape'){if(!$('#v3-profile-menu').hidden)closeProfile(true);if(root.classList.contains('v3-mobile-open'))closeMobile();}});
    const search=$('[data-menu-search]');
    if(search)search.addEventListener('input',()=>{
        const query=search.value.trim().toLocaleLowerCase('id-ID');let visible=0;
        root.querySelectorAll('[data-menu-result]').forEach(link=>{link.hidden=!link.textContent.toLocaleLowerCase('id-ID').includes(query);if(!link.hidden)visible++;});
        $('[data-menu-empty]').hidden=visible>0;
    });
    $('[data-page-period]')?.addEventListener('click',()=>{
        const field=root.querySelector('#main-content input[name="cutoff"],#main-content input[name="from"]');
        if(field){field.closest('details')?.setAttribute('open','');field.scrollIntoView({block:'center',behavior:'smooth'});field.focus({preventScroll:true});}
        else {const details=root.querySelector('.live-dashboard-details');if(details){details.open=true;details.scrollIntoView({block:'center'});}else $('[data-period-note]').hidden=!$('[data-period-note]').hidden;}
    });
    const observer=new ResizeObserver(()=>{if(!root.isConnected)observer.disconnect();else sync();});observer.observe(root);sync();
}
