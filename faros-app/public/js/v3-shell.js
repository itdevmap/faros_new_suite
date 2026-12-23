/* Reusable presentation shell for newly authorized V3 pages. Existing Dashboard behavior retained. */
import {mount as mountGlobalSource} from './global-source.js';
import {mountDateFilters} from './period-filters.js?v=20261222-shared-period';
export function mountShell(root) {
    mountGlobalSource(root);
    mountDateFilters(root);
    const $ = selector => root.querySelector(selector);
    const sidebar = $('#v3-sidebar');
    const trigger = $('[data-v3-sidebar-toggle]');
    const scrim = $('[data-v3-sidebar-scrim]');
    const contextTrigger = $('[data-v3-context-toggle]');
    const contextPanel = $('#v3-context-panel');
    const profileTrigger = $('[data-v3-profile-toggle]');
    const profileMenu = $('#v3-profile-menu');
    const periodPicker = $('[data-workspace-period]');
    const mobile = matchMedia('(max-width: 760px)');
    const compact = matchMedia('(max-width: 1200px)');
    const sidebarPreference = 'faros.workspace.sidebarCollapsed';
    try {
        root.classList.toggle('v3-collapsed', sessionStorage.getItem(sidebarPreference) === 'true');
    } catch {
        // Keep the pre-paint state when browser storage is unavailable.
    }

    if (periodPicker) {
        const syncPeriodFields = () => {
            const range = periodPicker.querySelector('[name="period_mode"]:checked')?.value === 'range';
            periodPicker.querySelector('[name="month"]').disabled = range;
            periodPicker.querySelectorAll('.v3-period-range input').forEach(input => input.disabled = !range);
        };
        periodPicker.addEventListener('change', syncPeriodFields);
        syncPeriodFields();
    }

    function setContext(open, focus = false) {
        if (!contextPanel || !contextTrigger) return;
        contextPanel.classList.toggle('is-open', open);
        contextTrigger.setAttribute('aria-expanded', String(open));
        if (open) contextPanel.querySelector('select')?.focus();
        else if (focus) contextTrigger.focus();
    }

    function setProfile(open, focus = false) {
        profileMenu.hidden = !open;
        profileTrigger.setAttribute('aria-expanded', String(open));
        if (focus) profileTrigger.focus();
    }

    function sync() {
        if (!mobile.matches) root.classList.remove('v3-mobile-open');
        const open = root.classList.contains('v3-mobile-open');
        const expanded = mobile.matches ? open : !root.classList.contains('v3-collapsed');
        scrim.hidden = !open;
        sidebar.inert = mobile.matches && !open;
        trigger.setAttribute('aria-expanded', String(expanded));
        const label = expanded ? (mobile.matches ? 'Tutup navigasi' : 'Ciutkan navigasi') : 'Buka navigasi';
        trigger.setAttribute('aria-label', label);
        trigger.title = label;
        if (!compact.matches) setContext(false);
    }

    function closeMobile() {
        root.classList.remove('v3-mobile-open');
        sync();
        trigger.focus();
    }

    root.addEventListener('click', event => {
        if (periodPicker?.open && !periodPicker.contains(event.target) && !event.target.closest('[data-page-period]')) periodPicker.open = false;
        if (contextPanel && !event.target.closest('#v3-context-panel, [data-v3-context-toggle]')) setContext(false);
        if (!event.target.closest('#v3-profile-menu, [data-v3-profile-toggle]')) setProfile(false);
        const button = event.target.closest('button,a');
        if (!button) return;
        if (button === contextTrigger) setContext(!contextPanel.classList.contains('is-open'));
        if (button === profileTrigger) setProfile(profileMenu.hidden);
        if (button === trigger) {
            if (mobile.matches) {
                root.classList.toggle('v3-mobile-open');
                sync();
                if (!sidebar.inert) (sidebar.querySelector('[aria-current="page"]') || sidebar.querySelector('.v3-nav'))?.focus();
            } else {
                const collapsed = root.classList.toggle('v3-collapsed');
                try { sessionStorage.setItem(sidebarPreference, String(collapsed)); } catch {
                    // The toggle remains usable even without persistence.
                }
                sync();
            }
        }
        if (button === scrim) closeMobile();
        if(button.matches('[data-v3-reference-toggle]')){event.preventDefault();const info=$('#v3-reference-info');info.hidden=!info.hidden;if(!info.hidden)info.scrollIntoView({block:'nearest'});}
        if(button.matches('[data-open-mailbox]')){event.preventDefault();const settings=$('#mailbox-settings');if(settings){settings.open=true;settings.scrollIntoView({block:'start',behavior:'smooth'});settings.querySelector('summary')?.focus();}}
    });
    root.addEventListener('keydown', event => {
        if (event.key !== 'Escape') return;
        const headingInfo = root.querySelector('.v3-heading-info[open]');
        if (contextPanel?.classList.contains('is-open')) setContext(false, true);
        else if (!profileMenu.hidden) setProfile(false, true);
        else if (periodPicker?.open) {
            periodPicker.open = false;
            periodPicker.querySelector('summary').focus();
        }
        else if (headingInfo) {
            headingInfo.open = false;
            headingInfo.querySelector('summary').focus();
        } else if (root.classList.contains('v3-mobile-open')) closeMobile();
    });
    const search=$('[data-menu-search]');
    if(search)search.addEventListener('input',()=>{
        const query=search.value.trim().toLocaleLowerCase('id-ID');let visible=0;
        root.querySelectorAll('[data-menu-result]').forEach(link=>{link.hidden=!link.textContent.toLocaleLowerCase('id-ID').includes(query);if(!link.hidden)visible++;});
        $('[data-menu-empty]').hidden=visible>0;
    });
    $('[data-page-period]')?.addEventListener('click',()=>{
        if (periodPicker) {
            periodPicker.open = true;
            periodPicker.querySelector('input[name="period_mode"]:checked')?.focus();
            return;
        }
        const headerDatePicker = root.querySelector('header [data-date-filter]');
        if (headerDatePicker) { headerDatePicker.open = true; headerDatePicker.querySelector('summary').focus(); return; }
        const field=root.querySelector('#main-content [data-page-period-field]')
            ?? root.querySelector('#main-content input[name="cutoff"],#main-content input[name="from"]');
        const localPicker = field?.closest('[data-date-filter]') ?? root.querySelector('#main-content [data-date-filter]');
        if (localPicker) { localPicker.open = true; localPicker.querySelector('summary').focus(); return; }
        if(field){field.closest('details')?.setAttribute('open','');field.scrollIntoView({block:'center',behavior:'smooth'});field.focus({preventScroll:true});}
        else {const details=root.querySelector('.live-dashboard-details');if(details){details.open=true;details.scrollIntoView({block:'center'});}else $('[data-period-note]').hidden=!$('[data-period-note]').hidden;}
    });
    const observer=new ResizeObserver(()=>{if(!root.isConnected)observer.disconnect();else sync();});observer.observe(root);sync();
}
