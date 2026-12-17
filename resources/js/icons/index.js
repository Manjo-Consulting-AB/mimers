/*
 * Ikonlistan, se issue 282 och [[ADR-0057 Ikoner och typsnitt]] § 1.
 *
 * **Nyckeln är en roll och inte ikonens namn.** Sidorna väljer `task`,
 * `cost` och `document`, aldrig `circle-check`, `coins` eller
 * `file-text`. Byter vi ikon för kostnader ändras en rad här, och ingen sida
 * behöver röras.
 *
 * **Varje post är Lucides nodformat**, `[['path', { d: '…' }]]`, kopierat ur
 * `lucide-static` 1.59.0. Ingen SVG-markup som sträng och ingen
 * `v-html` — `UiIcon` ritar noderna med `h()`. Licensen ligger oförändrad
 * i `LICENSE` bredvid.
 *
 * **Listan är sluten.** En ny ikon kopieras ur Lucide, får ett rollnamn och
 * läggs till här. En ikon som Lucide saknar ritas inte för hand i en
 * komponent, utan blir en fråga i PR:en.
 */
export const icons = {
    // house · lucide-static 1.59.0
    dashboard: [
        ['path', { d: 'M15 21v-8a1 1 0 0 0-1-1h-4a1 1 0 0 0-1 1v8' }],
        ['path', { d: 'M3 10a2 2 0 0 1 .709-1.528l7-6a2 2 0 0 1 2.582 0l7 6A2 2 0 0 1 21 10v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z' }],
    ],
    // box · lucide-static 1.59.0
    container: [
        ['path', { d: 'M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z' }],
        ['path', { d: 'm3.3 7 8.7 5 8.7-5' }],
        ['path', { d: 'M12 22V12' }],
    ],
    // inbox · lucide-static 1.59.0
    inbox: [
        ['polyline', { points: '22 12 16 12 14 15 10 15 8 12 2 12' }],
        ['path', { d: 'M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z' }],
    ],
    // list-checks · lucide-static 1.59.0
    tasks: [
        ['path', { d: 'M13 5h8' }],
        ['path', { d: 'M13 12h8' }],
        ['path', { d: 'M13 19h8' }],
        ['path', { d: 'm3 17 2 2 4-4' }],
        ['path', { d: 'm3 7 2 2 4-4' }],
    ],
    // files · lucide-static 1.59.0
    documents: [
        ['path', { d: 'M15 2h-4a2 2 0 0 0-2 2v11a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2V8' }],
        ['path', { d: 'M16.706 2.706A2.4 2.4 0 0 0 15 2v5a1 1 0 0 0 1 1h5a2.4 2.4 0 0 0-.706-1.706z' }],
        ['path', { d: 'M5 7a2 2 0 0 0-2 2v11a2 2 0 0 0 2 2h8a2 2 0 0 0 1.732-1' }],
    ],
    // history · lucide-static 1.59.0
    history: [
        ['path', { d: 'M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8' }],
        ['path', { d: 'M3 3v5h5' }],
        ['path', { d: 'M12 7v5l4 2' }],
    ],
    // search · lucide-static 1.59.0
    search: [
        ['path', { d: 'm21 21-4.34-4.34' }],
        ['circle', { cx: '11', cy: '11', r: '8' }],
    ],
    // settings · lucide-static 1.59.0
    settings: [
        ['path', { d: 'M9.671 4.136a2.34 2.34 0 0 1 4.659 0 2.34 2.34 0 0 0 3.319 1.915 2.34 2.34 0 0 1 2.33 4.033 2.34 2.34 0 0 0 0 3.831 2.34 2.34 0 0 1-2.33 4.033 2.34 2.34 0 0 0-3.319 1.915 2.34 2.34 0 0 1-4.659 0 2.34 2.34 0 0 0-3.32-1.915 2.34 2.34 0 0 1-2.33-4.033 2.34 2.34 0 0 0 0-3.831A2.34 2.34 0 0 1 6.35 6.051a2.34 2.34 0 0 0 3.319-1.915' }],
        ['circle', { cx: '12', cy: '12', r: '3' }],
    ],
    // bell · lucide-static 1.59.0
    notifications: [
        ['path', { d: 'M10.268 21a2 2 0 0 0 3.464 0' }],
        ['path', { d: 'M3.262 15.326A1 1 0 0 0 4 17h16a1 1 0 0 0 .74-1.673C19.41 13.956 18 12.499 18 8A6 6 0 0 0 6 8c0 4.499-1.411 5.956-2.738 7.326' }],
    ],
    // star · lucide-static 1.59.0
    favorite: [
        ['path', { d: 'M11.525 2.295a.53.53 0 0 1 .95 0l2.31 4.679a2.123 2.123 0 0 0 1.595 1.16l5.166.756a.53.53 0 0 1 .294.904l-3.736 3.638a2.123 2.123 0 0 0-.611 1.878l.882 5.14a.53.53 0 0 1-.771.56l-4.618-2.428a2.122 2.122 0 0 0-1.973 0L6.396 21.01a.53.53 0 0 1-.77-.56l.881-5.139a2.122 2.122 0 0 0-.611-1.879L2.16 9.795a.53.53 0 0 1 .294-.906l5.165-.755a2.122 2.122 0 0 0 1.597-1.16z' }],
    ],
    // layout-dashboard · lucide-static 1.59.0
    overview: [
        ['rect', { width: '7', height: '9', x: '3', y: '3', rx: '1' }],
        ['rect', { width: '7', height: '5', x: '14', y: '3', rx: '1' }],
        ['rect', { width: '7', height: '9', x: '14', y: '12', rx: '1' }],
        ['rect', { width: '7', height: '5', x: '3', y: '16', rx: '1' }],
    ],
    // package · lucide-static 1.59.0
    item: [
        ['path', { d: 'M11 21.73a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73z' }],
        ['path', { d: 'M12 22V12' }],
        ['polyline', { points: '3.29 7 12 12 20.71 7' }],
        ['path', { d: 'm7.5 4.27 9 5.15' }],
    ],
    // circle-check · lucide-static 1.59.0
    task: [
        ['circle', { cx: '12', cy: '12', r: '10' }],
        ['path', { d: 'm16 9-5.5 5.5L8 12' }],
    ],
    // calendar-clock · lucide-static 1.59.0
    schedule: [
        ['path', { d: 'M16 14v2.2l1.6 1' }],
        ['path', { d: 'M16 2v3' }],
        ['path', { d: 'M21 7.338V5a2 2 0 00-2-2H5a2 2 0 00-2 2v14a2 2 0 002 2h2.338' }],
        ['path', { d: 'M3 9h5.859' }],
        ['path', { d: 'M8 2v3' }],
        ['circle', { cx: '16', cy: '16', r: '6' }],
    ],
    // coins · lucide-static 1.59.0
    cost: [
        ['path', { d: 'M13.744 17.736a6 6 0 1 1-7.48-7.48' }],
        ['path', { d: 'M15 6h1v4' }],
        ['path', { d: 'm6.134 14.768.866-.5 2 3.464' }],
        ['circle', { cx: '16', cy: '8', r: '6' }],
    ],
    // file-text · lucide-static 1.59.0
    document: [
        ['path', { d: 'M6 22a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h8a2.4 2.4 0 0 1 1.704.706l3.588 3.588A2.4 2.4 0 0 1 20 8v12a2 2 0 0 1-2 2z' }],
        ['path', { d: 'M14 2v5a1 1 0 0 0 1 1h5' }],
        ['path', { d: 'M10 9H8' }],
        ['path', { d: 'M16 13H8' }],
        ['path', { d: 'M16 17H8' }],
    ],
    // image · lucide-static 1.59.0
    image: [
        ['rect', { width: '18', height: '18', x: '3', y: '3', rx: '2', ry: '2' }],
        ['circle', { cx: '9', cy: '9', r: '2' }],
        ['path', { d: 'm21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21' }],
    ],
    // link-2 · lucide-static 1.59.0
    link: [
        ['path', { d: 'M9 17H7A5 5 0 0 1 7 7h2' }],
        ['path', { d: 'M15 7h2a5 5 0 1 1 0 10h-2' }],
        ['line', { x1: '8', x2: '16', y1: '12', y2: '12' }],
    ],
    // handshake · lucide-static 1.59.0
    loan: [
        ['path', { d: 'm11 17 2 2a1 1 0 1 0 3-3' }],
        ['path', { d: 'm14 14 2.5 2.5a1 1 0 1 0 3-3l-3.88-3.88a3 3 0 0 0-4.24 0l-.88.88a1 1 0 1 1-3-3l2.81-2.81a5.79 5.79 0 0 1 7.06-.87l.47.28a2 2 0 0 0 1.42.25L21 4' }],
        ['path', { d: 'm21 3 1 11h-2' }],
        ['path', { d: 'M3 3 2 14l6.5 6.5a1 1 0 1 0 3-3' }],
        ['path', { d: 'M3 4h8' }],
    ],
    // tag · lucide-static 1.59.0
    tag: [
        ['path', { d: 'M12.586 2.586A2 2 0 0 0 11.172 2H4a2 2 0 0 0-2 2v7.172a2 2 0 0 0 .586 1.414l8.704 8.704a2.426 2.426 0 0 0 3.42 0l6.58-6.58a2.426 2.426 0 0 0 0-3.42z' }],
        ['circle', { cx: '7.5', cy: '7.5', r: '.5', fill: 'currentColor' }],
    ],
    // folder-tree · lucide-static 1.59.0
    category: [
        ['path', { d: 'M20 10a1 1 0 0 0 1-1V6a1 1 0 0 0-1-1h-2.5a1 1 0 0 1-.8-.4l-.9-1.2A1 1 0 0 0 15 3h-2a1 1 0 0 0-1 1v5a1 1 0 0 0 1 1Z' }],
        ['path', { d: 'M20 21a1 1 0 0 0 1-1v-3a1 1 0 0 0-1-1h-2.9a1 1 0 0 1-.88-.55l-.42-.85a1 1 0 0 0-.92-.6H13a1 1 0 0 0-1 1v5a1 1 0 0 0 1 1Z' }],
        ['path', { d: 'M3 5a2 2 0 0 0 2 2h3' }],
        ['path', { d: 'M3 3v13a2 2 0 0 0 2 2h3' }],
    ],
    // network · lucide-static 1.59.0
    map: [
        ['rect', { x: '16', y: '16', width: '6', height: '6', rx: '1' }],
        ['rect', { x: '2', y: '16', width: '6', height: '6', rx: '1' }],
        ['rect', { x: '9', y: '2', width: '6', height: '6', rx: '1' }],
        ['path', { d: 'M5 16v-3a1 1 0 0 1 1-1h12a1 1 0 0 1 1 1v3' }],
        ['path', { d: 'M12 12V8' }],
    ],
    // lightbulb · lucide-static 1.59.0
    tip: [
        ['path', { d: 'M15 14c.2-1 .7-1.7 1.5-2.5 1-.9 1.5-2.2 1.5-3.5A6 6 0 0 0 6 8c0 1 .2 2.2 1.5 3.5.7.7 1.3 1.5 1.5 2.5' }],
        ['path', { d: 'M9 18h6' }],
        ['path', { d: 'M10 22h4' }],
    ],
    // plus · lucide-static 1.59.0
    add: [
        ['path', { d: 'M5 12h14' }],
        ['path', { d: 'M12 5v14' }],
    ],
    // pencil · lucide-static 1.59.0
    edit: [
        ['path', { d: 'M21.174 6.812a1 1 0 0 0-3.986-3.987L3.842 16.174a2 2 0 0 0-.5.83l-1.321 4.352a.5.5 0 0 0 .623.622l4.353-1.32a2 2 0 0 0 .83-.497z' }],
        ['path', { d: 'm15 5 4 4' }],
    ],
    // ellipsis · lucide-static 1.59.0
    more: [
        ['circle', { cx: '12', cy: '12', r: '1' }],
        ['circle', { cx: '19', cy: '12', r: '1' }],
        ['circle', { cx: '5', cy: '12', r: '1' }],
    ],
    // trash-2 · lucide-static 1.59.0
    trash: [
        ['path', { d: 'M10 11v6' }],
        ['path', { d: 'M14 11v6' }],
        ['path', { d: 'M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6' }],
        ['path', { d: 'M3 6h18' }],
        ['path', { d: 'M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2' }],
    ],
    // users · lucide-static 1.59.0
    share: [
        ['path', { d: 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2' }],
        ['path', { d: 'M16 3.128a4 4 0 0 1 0 7.744' }],
        ['path', { d: 'M22 21v-2a4 4 0 0 0-3-3.87' }],
        ['circle', { cx: '9', cy: '7', r: '4' }],
    ],
    // download · lucide-static 1.59.0
    export: [
        ['path', { d: 'M12 15V3' }],
        ['path', { d: 'M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4' }],
        ['path', { d: 'm7 10 5 5 5-5' }],
    ],
    // download · lucide-static 1.59.0
    download: [
        ['path', { d: 'M12 15V3' }],
        ['path', { d: 'M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4' }],
        ['path', { d: 'm7 10 5 5 5-5' }],
    ],
    // upload · lucide-static 1.59.0
    upload: [
        ['path', { d: 'M12 3v12' }],
        ['path', { d: 'm17 8-5-5-5 5' }],
        ['path', { d: 'M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4' }],
    ],
    // x · lucide-static 1.59.0
    close: [
        ['path', { d: 'M18 6 6 18' }],
        ['path', { d: 'm6 6 12 12' }],
    ],
    // check · lucide-static 1.59.0
    check: [
        ['path', { d: 'M20 6 9 17l-5-5' }],
    ],
    // chevron-right · lucide-static 1.59.0
    'chevron-right': [
        ['path', { d: 'm9 18 6-6-6-6' }],
    ],
    // chevron-down · lucide-static 1.59.0
    'chevron-down': [
        ['path', { d: 'm6 9 6 6 6-6' }],
    ],
    // arrow-right · lucide-static 1.59.0
    'arrow-right': [
        ['path', { d: 'M5 12h14' }],
        ['path', { d: 'm12 5 7 7-7 7' }],
    ],
    // triangle-alert · lucide-static 1.59.0
    warning: [
        ['path', { d: 'm21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3' }],
        ['path', { d: 'M12 9v4' }],
        ['path', { d: 'M12 17h.01' }],
    ],
    // clock-alert · lucide-static 1.59.0
    overdue: [
        ['path', { d: 'M12 6v6l4 2' }],
        ['path', { d: 'M20 12v5' }],
        ['path', { d: 'M20 21h.01' }],
        ['path', { d: 'M21.25 8.2A10 10 0 1 0 16 21.16' }],
    ],
    // camera · lucide-static 1.59.0
    camera: [
        ['path', { d: 'M13.997 4a2 2 0 0 1 1.76 1.05l.486.9A2 2 0 0 0 18.003 7H20a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V9a2 2 0 0 1 2-2h1.997a2 2 0 0 0 1.759-1.048l.489-.904A2 2 0 0 1 10.004 4z' }],
        ['circle', { cx: '12', cy: '13', r: '3' }],
    ],
    // menu · lucide-static 1.59.0
    menu: [
        ['path', { d: 'M4 5h16' }],
        ['path', { d: 'M4 12h16' }],
        ['path', { d: 'M4 19h16' }],
    ],
    // calendar · lucide-static 1.59.0
    calendar: [
        ['path', { d: 'M8 2v3' }],
        ['path', { d: 'M16 2v3' }],
        ['rect', { x: '3', y: '3', width: '18', height: '18', rx: '2' }],
        ['path', { d: 'M3 9h18' }],
    ],
    // ellipsis-vertical · lucide-static 1.59.0
    'more-vertical': [
        ['circle', { cx: '12', cy: '12', r: '1' }],
        ['circle', { cx: '12', cy: '5', r: '1' }],
        ['circle', { cx: '12', cy: '19', r: '1' }],
    ],
    // chevron-left · lucide-static 1.59.0
    'chevron-left': [
        ['path', { d: 'm15 18-6-6 6-6' }],
    ],
    // mail · lucide-static 1.59.0
    mail: [
        ['path', { d: 'm22 7-8.991 5.727a2 2 0 0 1-2.009 0L2 7' }],
        ['rect', { x: '2', y: '4', width: '20', height: '16', rx: '2' }],
    ],
    // eye · lucide-static 1.59.0
    open: [
        ['path', { d: 'M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0' }],
        ['circle', { cx: '12', cy: '12', r: '3' }],
    ],
    // arrow-up · lucide-static 1.59.0
    'move-up': [
        ['path', { d: 'm5 12 7-7 7 7' }],
        ['path', { d: 'M12 19V5' }],
    ],
    // arrow-down · lucide-static 1.59.0
    'move-down': [
        ['path', { d: 'M12 5v14' }],
        ['path', { d: 'm19 12-7 7-7-7' }],
    ],
    // grip-vertical · lucide-static 1.59.0
    drag: [
        ['circle', { cx: '9', cy: '12', r: '1' }],
        ['circle', { cx: '9', cy: '5', r: '1' }],
        ['circle', { cx: '9', cy: '19', r: '1' }],
        ['circle', { cx: '15', cy: '12', r: '1' }],
        ['circle', { cx: '15', cy: '5', r: '1' }],
        ['circle', { cx: '15', cy: '19', r: '1' }],
    ],
    // lock · lucide-static 1.59.0
    lock: [
        ['rect', { width: '18', height: '11', x: '3', y: '11', rx: '2', ry: '2' }],
        ['path', { d: 'M7 11V7a5 5 0 0 1 10 0v4' }],
    ],
    // circle-question-mark · lucide-static 1.59.0
    help: [
        ['circle', { cx: '12', cy: '12', r: '10' }],
        ['path', { d: 'M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3' }],
        ['path', { d: 'M12 17h.01' }],
    ],
    // info · lucide-static 1.59.0
    info: [
        ['circle', { cx: '12', cy: '12', r: '10' }],
        ['path', { d: 'M12 16v-4' }],
        ['path', { d: 'M12 8h.01' }],
    ],
    // maximize-2 · lucide-static 1.59.0
    fullscreen: [
        ['path', { d: 'M15 3h6v6' }],
        ['path', { d: 'm21 3-7 7' }],
        ['path', { d: 'm3 21 7-7' }],
        ['path', { d: 'M9 21H3v-6' }],
    ],
    // minimize-2 · lucide-static 1.59.0
    'fullscreen-exit': [
        ['path', { d: 'm14 10 7-7' }],
        ['path', { d: 'M20 10h-6V4' }],
        ['path', { d: 'm3 21 7-7' }],
        ['path', { d: 'M4 14h6v6' }],
    ],
    // maximize · lucide-static 1.59.0
    fit: [
        ['path', { d: 'M8 3H5a2 2 0 0 0-2 2v3' }],
        ['path', { d: 'M21 8V5a2 2 0 0 0-2-2h-3' }],
        ['path', { d: 'M3 16v3a2 2 0 0 0 2 2h3' }],
        ['path', { d: 'M16 21h3a2 2 0 0 0 2-2v-3' }],
    ],
    // chevrons-up-down · lucide-static 1.59.0
    'expand-all': [
        ['path', { d: 'm7 15 5 5 5-5' }],
        ['path', { d: 'm7 9 5-5 5 5' }],
    ],
    // house · lucide-static 1.59.0
    'landing-home': [
        ['path', { d: 'M15 21v-8a1 1 0 0 0-1-1h-4a1 1 0 0 0-1 1v8' }],
        ['path', { d: 'M3 10a2 2 0 0 1 .709-1.528l7-6a2 2 0 0 1 2.582 0l7 6A2 2 0 0 1 21 10v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z' }],
    ],
    // car · lucide-static 1.59.0
    'landing-vehicles': [
        ['path', { d: 'M19 17h2c.6 0 1-.4 1-1v-3c0-.9-.7-1.7-1.5-1.9C18.7 10.6 16 10 16 10s-1.3-1.4-2.2-2.3c-.5-.4-1.1-.7-1.8-.7H5c-.6 0-1.1.4-1.4.9l-1.4 2.9A3.7 3.7 0 0 0 2 12v4c0 .6.4 1 1 1h2' }],
        ['circle', { cx: '7', cy: '17', r: '2' }],
        ['path', { d: 'M9 17h6' }],
        ['circle', { cx: '17', cy: '17', r: '2' }],
    ],
    // sailboat · lucide-static 1.59.0
    'landing-boat': [
        ['path', { d: 'M10 2v15' }],
        ['path', { d: 'M7 22a4 4 0 0 1-4-4 1 1 0 0 1 1-1h16a1 1 0 0 1 1 1 4 4 0 0 1-4 4z' }],
        ['path', { d: 'M9.159 2.46a1 1 0 0 1 1.521-.193l9.977 8.98A1 1 0 0 1 20 13H4a1 1 0 0 1-.824-1.567z' }],
    ],
    // warehouse · lucide-static 1.59.0
    'landing-business': [
        ['path', { d: 'M18 21V10a1 1 0 0 0-1-1H7a1 1 0 0 0-1 1v11' }],
        ['path', { d: 'M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V8a2 2 0 0 1 1.132-1.803l7.95-3.974a2 2 0 0 1 1.837 0l7.948 3.974A2 2 0 0 1 22 8z' }],
        ['path', { d: 'M6 13h12' }],
        ['path', { d: 'M6 17h12' }],
    ],
    // drafting-compass · lucide-static 1.59.0
    'landing-projects': [
        ['path', { d: 'm12.99 6.74 1.93 3.44' }],
        ['path', { d: 'M19.136 12a10 10 0 0 1-14.271 0' }],
        ['path', { d: 'm21 21-2.16-3.84' }],
        ['path', { d: 'm3 21 8.02-14.26' }],
        ['circle', { cx: '12', cy: '5', r: '2' }],
    ],
    // heart · lucide-static 1.59.0
    'landing-something-else': [
        ['path', { d: 'M2 9.5a5.5 5.5 0 0 1 9.591-3.676.56.56 0 0 0 .818 0A5.49 5.49 0 0 1 22 9.5c0 2.29-1.5 4-3 5.5l-5.492 5.313a2 2 0 0 1-3 .019L5 15c-1.5-1.5-3-3.2-3-5.5' }],
    ],
    // chef-hat · lucide-static 1.59.0
    'landing-recipes': [
        ['path', { d: 'M10 11v5' }],
        ['path', { d: 'M14 11v5' }],
        ['path', { d: 'M6 12.65c0-.457-.316-.844-.727-1.041A4 4 0 0 1 7.52 4.034a1.53 1.53 0 0 0 1.367-.547 4 4 0 0 1 6.225 0 1.53 1.53 0 0 0 1.367.547 4 4 0 0 1 2.248 7.575c-.411.197-.727.584-.727 1.04V19a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2z' }],
        ['path', { d: 'M6 16h12' }],
    ],
    // paw-print · lucide-static 1.59.0
    'landing-pets': [
        ['circle', { cx: '11', cy: '4', r: '2' }],
        ['circle', { cx: '18', cy: '8', r: '2' }],
        ['circle', { cx: '20', cy: '16', r: '2' }],
        ['path', { d: 'M9 10a5 5 0 0 1 5 5v3.5a3.5 3.5 0 0 1-6.84 1.045q-.64-2.065-2.7-2.705A3.5 3.5 0 0 1 5.5 10Z' }],
    ],
    // network · lucide-static 1.59.0
    'landing-network': [
        ['rect', { x: '16', y: '16', width: '6', height: '6', rx: '1' }],
        ['rect', { x: '2', y: '16', width: '6', height: '6', rx: '1' }],
        ['rect', { x: '9', y: '2', width: '6', height: '6', rx: '1' }],
        ['path', { d: 'M5 16v-3a1 1 0 0 1 1-1h12a1 1 0 0 1 1 1v3' }],
        ['path', { d: 'M12 12V8' }],
    ],
    // wallet · lucide-static 1.59.0
    'landing-finances': [
        ['path', { d: 'M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1' }],
        ['path', { d: 'M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4' }],
    ],
    // plane · lucide-static 1.59.0
    'landing-travel': [
        ['path', { d: 'M17.8 19.2 16 11l3.5-3.5C21 6 21.5 4 21 3c-1-.5-3 0-4.5 1.5L13 8 4.8 6.2c-.5-.1-.9.1-1.1.5l-.3.5c-.2.5-.1 1 .3 1.3L9 12l-2 3H4l-1 1 3 2 2 3 1-1v-3l3-2 3.5 5.3c.3.4.8.5 1.3.3l.5-.2c.4-.3.6-.7.5-1.2' }],
    ],
    // graduation-cap · lucide-static 1.59.0
    'landing-studies': [
        ['path', { d: 'M21.42 10.922a1 1 0 0 0-.019-1.838L12.83 5.18a2 2 0 0 0-1.66 0L2.6 9.08a1 1 0 0 0 0 1.832l8.57 3.908a2 2 0 0 0 1.66 0z' }],
        ['path', { d: 'M22 10v6' }],
        ['path', { d: 'M6 12.5V16a6 3 0 0 0 12 0v-3.5' }],
    ],
    // notebook-pen · lucide-static 1.59.0
    'landing-logbook': [
        ['path', { d: 'M13.4 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-7.4' }],
        ['path', { d: 'M2 6h4' }],
        ['path', { d: 'M2 10h4' }],
        ['path', { d: 'M2 14h4' }],
        ['path', { d: 'M2 18h4' }],
        ['path', { d: 'M21.378 5.626a1 1 0 1 0-3.004-3.004l-5.01 5.012a2 2 0 0 0-.506.854l-.837 2.87a.5.5 0 0 0 .62.62l2.87-.837a2 2 0 0 0 .854-.506z' }],
    ],
    // Filmen i AI-avsnittet (M169 · issue 772 · [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-17 (2) punkt 5).
    // play · lucide-static 1.59.0
    'media-play': [
        ['path', { d: 'M5 5a2 2 0 0 1 3.008-1.728l11.997 6.998a2 2 0 0 1 .003 3.458l-12 7A2 2 0 0 1 5 19z' }],
    ],
    // pause · lucide-static 1.59.0
    'media-pause': [
        ['rect', { x: '14', y: '3', width: '5', height: '18', rx: '1' }],
        ['rect', { x: '5', y: '3', width: '5', height: '18', rx: '1' }],
    ],
    // Anteckningens verktygsrad (M167 · issue 2483 · [[ADR-0127 Anteckningens verktyg]] § 2).
    // bold · lucide-static 1.59.0
    'format-bold': [
        ['path', { d: 'M6 12h9a4 4 0 0 1 0 8H7a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1h7a4 4 0 0 1 0 8' }],
    ],
    // italic · lucide-static 1.59.0
    'format-italic': [
        ['line', { x1: '19', x2: '10', y1: '4', y2: '4' }],
        ['line', { x1: '14', x2: '5', y1: '20', y2: '20' }],
        ['line', { x1: '15', x2: '9', y1: '4', y2: '20' }],
    ],
    // strikethrough · lucide-static 1.59.0
    'format-strikethrough': [
        ['path', { d: 'M16 4H9a3 3 0 0 0-2.83 4' }],
        ['path', { d: 'M14 12a4 4 0 0 1 0 8H6' }],
        ['line', { x1: '4', x2: '20', y1: '12', y2: '12' }],
    ],
    // heading-2 · lucide-static 1.59.0
    'format-heading': [
        ['path', { d: 'M4 12h8' }],
        ['path', { d: 'M4 18V6' }],
        ['path', { d: 'M12 18V6' }],
        ['path', { d: 'M21 18h-4c0-4 4-3 4-6 0-1.5-2-2.5-4-1' }],
    ],
    // list · lucide-static 1.59.0
    'format-list': [
        ['path', { d: 'M3 5h.01' }],
        ['path', { d: 'M3 12h.01' }],
        ['path', { d: 'M3 19h.01' }],
        ['path', { d: 'M8 5h13' }],
        ['path', { d: 'M8 12h13' }],
        ['path', { d: 'M8 19h13' }],
    ],
    // list-ordered · lucide-static 1.59.0
    'format-list-ordered': [
        ['path', { d: 'M11 5h10' }],
        ['path', { d: 'M11 12h10' }],
        ['path', { d: 'M11 19h10' }],
        ['path', { d: 'M4 4h1v5' }],
        ['path', { d: 'M4 9h2' }],
        ['path', { d: 'M6.5 20H3.4c0-1 2.6-1.925 2.6-3.5a1.5 1.5 0 0 0-2.6-1.02' }],
    ],
    // list-todo · lucide-static 1.59.0
    'format-checklist': [
        ['path', { d: 'M13 5h8' }],
        ['path', { d: 'M13 12h8' }],
        ['path', { d: 'M13 19h8' }],
        ['path', { d: 'm3 17 2 2 4-4' }],
        ['rect', { x: '3', y: '4', width: '6', height: '6', rx: '1' }],
    ],
    // link · lucide-static 1.59.0
    'format-link': [
        ['path', { d: 'm11 6 1.5-1.5a5 5 0 0 1 8.415 3.51A5 5 0 0 1 19.5 11.5L18 13' }],
        ['path', { d: 'm13 18-1.5 1.5a5 5 0 0 1-8.415-3.51A5 5 0 0 1 4.5 12.5L6 11' }],
        ['path', { d: 'm9 15 6-6' }],
    ],
    // brackets · lucide-static 1.59.0
    'format-item-link': [
        ['path', { d: 'M16 3h3a1 1 0 0 1 1 1v16a1 1 0 0 1-1 1h-3' }],
        ['path', { d: 'M8 21H5a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h3' }],
    ],
};
