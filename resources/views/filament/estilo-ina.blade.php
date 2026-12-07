<style>
    .fi-body { background: #f2f7f4; }
    .dark .fi-body { background: #111a17; }
    .fi-topbar { box-shadow: 0 1px 0 #54806930; }
    .fi-logo { letter-spacing: -.045em; font-weight: 800; }
    .ina-home { background: #173e32; color: #fff; border-radius: 1rem; padding: clamp(1.4rem,4vw,3rem); border-top: 4px solid #c39753; }
    .ina-home h2 { font-size: clamp(1.5rem,3vw,2.4rem); font-weight: 750; letter-spacing: -.035em; }
    .ina-home p { margin-top: .5rem; color: #dfede5; }
    .ina-home-grid { display: grid; grid-template-columns: repeat(auto-fit,minmax(min(100%,15rem),1fr)); gap: 1rem; }
    .ina-home-grid .fi-section { height: 100%; }
    .ina-home-grid .fi-section-content > p { margin-bottom: 1rem; }
    .fi-simple-layout { background: radial-gradient(ellipse at 25% 0%, #dfeee5, transparent 62%); }
    .dark .fi-simple-layout { background: radial-gradient(ellipse at 25% 0%, #203e32, transparent 65%); }
    .fi-simple-main { border-top: 4px solid #c39753; border-radius: 1.25rem; box-shadow: 0 20px 70px #112e2525; }
    .fi-sidebar-item.fi-active > .fi-sidebar-item-btn {
        border-radius: .7rem;
        box-shadow: inset 3px 0 0 #c39753;
        background-color: #e5efe9;
    }
    .dark .fi-sidebar-item.fi-active > .fi-sidebar-item-btn {
        background-color: #233b31;
    }
    :is(.ina-ops, .ina-audit) { --ops-line: #cdded5; --ops-tint: #edf5f0; --ops-ink: #1c4637; --ops-hover: #e0eee5; display: grid; gap: 1.15rem; min-width: 0; }
    .dark :is(.ina-ops, .ina-audit) { --ops-line: #3d5649; --ops-tint: #20382f; --ops-ink: #c5efdb; --ops-hover: #29473a; }
    .ina-audit-note { padding: .85rem 1rem; border: 1px solid var(--ops-line); border-radius: .65rem; background: var(--ops-tint); overflow-wrap: anywhere; }
    .ina-audit-table { overflow-x: auto; border: 1px solid var(--ops-line); border-radius: .65rem; }
    .ina-audit table { width: 100%; min-width: 26rem; table-layout: fixed; border-collapse: collapse; font-size: .875rem; text-align: left; }
    .ina-audit th, .ina-audit td { padding: .7rem .85rem; vertical-align: top; overflow-wrap: anywhere; }
    .ina-audit thead, .ina-audit tbody th { background: var(--ops-tint); color: var(--ops-ink); }
    .ina-audit th:first-child { width: 26%; }
    .ina-audit tbody tr { border-top: 1px solid var(--ops-line); }
    .ina-audit-value { white-space: pre-wrap; }
    .ina-audit-value + .ina-audit-value { border-inline-start: 1px solid var(--ops-line); }
    .ina-ops-record { font-weight: 650; color: var(--ops-ink); }
    .ina-ops-record:hover { text-decoration: underline; }
    .ina-ops-pending { display: flex; flex-wrap: wrap; gap: .35rem; }
    .ina-ops-pending li { padding: .18rem .55rem; border: 1px solid var(--ops-line); border-radius: .45rem; background: var(--ops-tint); color: var(--ops-ink); }
    .ina-ops-pagination { margin-top: .9rem; }
    .ina-ops-nav { display: flex; flex-wrap: wrap; gap: .5rem; padding: .65rem; background: var(--ops-tint); border: 1px solid var(--ops-line); border-radius: .8rem; }
    .ina-ops-filter { display: flex; flex-wrap: wrap; align-items: center; gap: .75rem; padding: .85rem 1rem; border: 1px solid var(--ops-line); border-radius: .75rem; background: var(--ops-tint); font-weight: 600; }
    .ina-ops label select, .ina-ops label input { max-width: 100%; min-height: 2.6rem; }
    .ina-ops .ina-ops-grid { overflow: auto; border: 1px solid var(--ops-line); border-radius: .65rem; }
    .ina-ops table { width: 100%; min-width: 32rem; border-collapse: separate; border-spacing: 0; font-size: .875rem; text-align: left; }
    .ina-ops th, .ina-ops td { padding: .8rem 1rem; vertical-align: middle; }
    .ina-ops .ina-ops-comparacion th:first-child { width: 26%; }
    .ina-ops .ina-ops-comparacion th:not(:first-child), .ina-ops .ina-ops-comparacion td { width: 18.5%; text-align: center; }
    .ina-ops .ina-ops-empty { padding: 1.1rem 1.25rem; border: 1px solid var(--ops-line); border-radius: .65rem; background: var(--ops-tint); color: var(--ops-ink); font-size: .9rem; }
    .ina-ops thead th { background: var(--ops-tint); color: var(--ops-ink); border-bottom: 1px solid var(--ops-line); white-space: normal; line-height: 1.35; }
    .ina-ops tbody tr + tr > * { border-top: 1px solid var(--ops-line); }
    .ina-ops tbody tr:hover { background: var(--ops-hover); }
    .ina-ops button.ina-ops-value { background: var(--ops-tint); color: var(--ops-ink); border: 1px solid var(--ops-line); border-radius: .5rem; padding: .35rem .65rem; min-width: 2.75rem; font-weight: 650; font-variant-numeric: tabular-nums; white-space: nowrap; }
    .ina-ops button.ina-ops-value:hover, .ina-ops button.ina-ops-value[aria-pressed="true"] { background: var(--ops-hover); box-shadow: inset 0 -2px #b48a47; }
    .ina-ops .ina-ops-note { border-inline-start: 3px solid #b48a47; background: var(--ops-tint); border-radius: .3rem; padding: .65rem .8rem; }
    .ina-ops .ina-ops-form { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 19rem), 1fr)); align-items: end; gap: 1rem; }
    .ina-ops .ina-ops-form label { display: grid; gap: .35rem; font-weight: 600; }
    .ina-ops .ina-ops-form select { width: 100%; margin-inline-start: 0; }
    .ina-ops .ina-ops-form .ina-ops-wide { grid-column: 1 / -1; }

</style>
