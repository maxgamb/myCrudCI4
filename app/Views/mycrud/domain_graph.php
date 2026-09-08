<?php
// Presentation only: preserve analyzer output, including every FK column pair.
$graphData = [
    'resources' => array_values((array) ($analysis['resources'] ?? [])),
    'relations' => array_values((array) ($analysis['relations'] ?? [])),
    'rootCandidates' => array_values((array) ($analysis['rootCandidates'] ?? [])),
];
?>
<div id="domain-graph-ui">
    <p class="text-muted">Read-only schema graph. Arrows: child FK → referenced parent. Dashed node border: Potential Structural Root (a structural hypothesis, not a business aggregate). Focus includes direct FK neighbours only.</p>
    <div class="d-flex flex-wrap gap-3 mb-3">
        <label>Classification<select class="form-select" id="dg-class"><option value="">All classifications</option><?php foreach (['master', 'transactional', 'dependent', 'lookup', 'pivot', 'view'] as $role): ?><option value="<?= esc($role) ?>"><?= esc(ucfirst($role)) ?></option><?php endforeach ?></select></label>
        <label>Search table<input class="form-control" type="search" id="dg-search" placeholder="Table name"></label>
        <label>Focus table / root<select class="form-select" id="dg-focus"><option value="">Entire graph</option></select></label>
        <div class="align-self-end d-flex gap-2">
            <button type="button" class="btn btn-outline-secondary" id="dg-in" aria-label="Zoom in">+</button>
            <button type="button" class="btn btn-outline-secondary" id="dg-out" aria-label="Zoom out">−</button>
            <button type="button" class="btn btn-outline-secondary" id="dg-fit">Fit to window</button>
            <output id="dg-zoom" class="align-self-center small" aria-live="polite" aria-label="Graph zoom"></output>
            <button type="button" class="btn btn-outline-secondary" id="dg-toggle-details" aria-controls="dg-panel" aria-expanded="true">Hide details</button>
            <button type="button" class="btn btn-outline-secondary" id="dg-reset">Reset</button>
        </div>
    </div>
    <p id="dg-status" class="small" role="status" aria-live="polite"></p>
    <div class="row g-3">
        <div class="col-lg-8" id="dg-canvas-column">
            <div id="dg-viewport" class="border rounded overflow-auto" style="height: 580px; background: var(--bs-tertiary-bg)">
                <svg id="dg-svg" xmlns="http://www.w3.org/2000/svg" role="group" aria-label="Foreign-key graph. Tab to a table and press Enter to inspect." style="display:block; max-width:none; max-height:none"></svg>
            </div>
            <p class="small text-muted mt-2">Scroll to pan; use the + / − buttons to zoom. Closing details enlarges the graph; Fit to window shows the entire graph. Select a node with click, Enter or Space. The selected table and its direct FKs are highlighted. Filters also apply to the focused neighbourhood.</p>
        </div>
        <aside class="col-lg-4" id="dg-panel" aria-label="Table details">
            <div class="card"><div class="card-header d-flex justify-content-between align-items-center"><strong>Table details</strong><button type="button" class="btn-close" id="dg-close-details" aria-label="Close table details"></button></div><div class="card-body" id="dg-details" style="max-height:580px; overflow:auto" aria-live="polite">Select a table to inspect its analysis and declared foreign keys.</div></div>
        </aside>
    </div>
    <noscript><p class="alert alert-warning">JavaScript is required for the interactive graph. The Analysis view contains all results and foreign keys.</p></noscript>
</div>
<script type="application/json" id="dg-data"><?= json_encode($graphData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    'use strict';
    const data = JSON.parse(document.getElementById('dg-data').textContent);
    const byTable = new Map(data.resources.map(resource => [resource.table, resource]));
    const roots = new Map(data.rootCandidates.map(root => [root.table, root.score]));
    const isRoot = resource => roots.has(resource.table) || Boolean(resource.rootCandidate);
    const rootScore = resource => roots.get(resource.table) ?? resource.rootScore;
    const relations = data.relations.filter(fk => byTable.has(fk.childTable) && byTable.has(fk.parentTable));
    const get = id => document.getElementById('dg-' + id);
    const svg = get('svg'), details = get('details');
    const colors = {master:'#0d6efd', transactional:'#198754', dependent:'#806000', lookup:'#087990', pivot:'#6c757d', view:'#343a40'};
    const sorted = [...data.resources].sort((a, b) => a.table.localeCompare(b.table));
    let zoom = 1, selected = null, autoFit = true;
    const viewport = get('viewport');
    function setDetailsOpen(open) {
        if (get('panel').hidden === !open) return;
        const previousWidth = viewport.getBoundingClientRect().width;
        get('panel').hidden = !open;
        get('canvas-column').classList.toggle('col-lg-8', open);
        get('canvas-column').classList.toggle('col-12', !open);
        get('toggle-details').setAttribute('aria-expanded', String(open));
        get('toggle-details').textContent = open ? 'Hide details' : 'Show details';
        // Use the newly available width even when the previous fit was height-limited.
        // Keep vertical scrolling rather than leaving the graph at the old scale.
        if (previousWidth > 0 && viewport.clientWidth > 0) {
            autoFit = false;
            zoom *= viewport.getBoundingClientRect().width / previousWidth;
        }
        sizeGraph();
    }
    get('toggle-details').addEventListener('click', () => setDetailsOpen(get('panel').hidden));
    get('close-details').addEventListener('click', () => {
        setDetailsOpen(false);
        get('toggle-details').focus();
    });
    function sizeGraph() {
        const box = svg.viewBox.baseVal;
        if (!box.width || !viewport.clientWidth || !viewport.clientHeight) return;
        if (autoFit) zoom = Math.min(1, (viewport.clientWidth - 2) / box.width, (viewport.clientHeight - 2) / box.height);
        svg.setAttribute('width', box.width * zoom);
        svg.setAttribute('height', box.height * zoom);
        // Explicit CSS dimensions prevent responsive SVG rules from capping zoom.
        svg.style.width = (box.width * zoom) + 'px';
        svg.style.height = (box.height * zoom) + 'px';
        get('zoom').textContent = Math.round(zoom * 100) + '%';
        if (autoFit) viewport.scrollTo(0, 0);
    }
    function highlight() {
        const connected = new Set([selected]);
        relations.forEach(fk => {
            if (fk.childTable === selected) connected.add(fk.parentTable);
            if (fk.parentTable === selected) connected.add(fk.childTable);
        });
        svg.querySelectorAll('[data-table]').forEach(node => {
            const active = node.dataset.table === selected;
            node.setAttribute('aria-pressed', String(active));
            node.setAttribute('opacity', !selected || connected.has(node.dataset.table) ? '1' : '0.25');
            node.querySelector('rect:not([data-selection])').setAttribute('stroke-width', active ? '6' : '3');
            node.querySelector('[data-selection]').setAttribute('visibility', active ? 'visible' : 'hidden');
        });
        svg.querySelectorAll('[data-child]').forEach(edge => {
            const active = edge.dataset.child === selected || edge.dataset.parent === selected;
            edge.setAttribute('opacity', !selected || active ? '1' : '0.12');
            edge.setAttribute('stroke-width', selected && active ? '3' : '1.5');
            edge.setAttribute('stroke', selected && active ? '#0d6efd' : '#6c757d');
            edge.setAttribute('marker-end', selected && active ? 'url(#dg-arrow-active)' : 'url(#dg-arrow)');
        });
    }
    const ns = 'http://www.w3.org/2000/svg';
    function shape(tag, attrs, text) {
        const el = document.createElementNS(ns, tag);
        Object.entries(attrs).forEach(([key, value]) => el.setAttribute(key, value));
        if (text !== undefined) el.textContent = text;
        return el;
    }
    function paragraph(text, tag = 'p') {
        const el = document.createElement(tag);
        el.textContent = text;
        details.append(el);
        return el;
    }
    sorted.forEach(resource => {
        const option = document.createElement('option');
        option.value = resource.table;
        option.textContent = resource.table + (isRoot(resource) ? ' — Potential Structural Root' : '');
        get('focus').append(option);
    });
    function inspect(resource) {
        setDetailsOpen(true);
        selected = resource.table;
        highlight();
        details.replaceChildren();
        paragraph(resource.table, 'h3').className = 'h5';
        paragraph(resource.classificationLabel + ' · Confidence: ' + resource.confidence);
        paragraph((isRoot(resource) ? 'Potential Structural Root' : 'Not a Structural Root candidate') + ' · Score: ' + rootScore(resource) + '/20');
        (resource.evidence || []).forEach(evidence => paragraph(evidence));
        paragraph('Declared FK column pairs', 'h4').className = 'h6';
        const connected = relations.filter(fk => fk.childTable === resource.table || fk.parentTable === resource.table);
        if (!connected.length) paragraph('No declared FK relations.');
        connected.forEach(fk => paragraph(`${fk.childTable}.${fk.childColumn} → ${fk.parentTable}.${fk.parentColumn} [${fk.constraintName}] DELETE ${fk.deleteRule || '—'} / UPDATE ${fk.updateRule || '—'}`));
        const button = document.createElement('button');
        button.type = 'button'; button.className = 'btn btn-sm btn-outline-primary mb-3';
        button.textContent = 'Focus this table';
        button.addEventListener('click', () => { get('focus').value = resource.table; draw(); });
        details.append(button);
        // Reuse the rendered Analysis guidance, without recalculating it or copying IDs.
        const source = document.getElementById('resource-' + resource.table);
        const guidance = source?.querySelector('.collapse');
        if (guidance) {
            paragraph('Development guidance', 'h4').className = 'h6';
            const copy = guidance.cloneNode(true);
            copy.classList.remove('collapse');
            copy.removeAttribute('id');
            copy.querySelectorAll('[id]').forEach(el => el.removeAttribute('id'));
            copy.querySelectorAll('button, .collapse').forEach(el => el.remove());
            details.append(copy);
        }
    }
    function draw() {
        const focus = get('focus').value;
        const neighbours = new Set([focus]);
        if (focus) relations.forEach(fk => {
            if (fk.childTable === focus) neighbours.add(fk.parentTable);
            if (fk.parentTable === focus) neighbours.add(fk.childTable);
        });
        const search = get('search').value.trim().toLocaleLowerCase();
        const nodes = sorted.filter(resource => (!get('class').value || resource.classification === get('class').value)
            && resource.table.toLocaleLowerCase().includes(search) && (!focus || neighbours.has(resource.table)));
        const visible = new Set(nodes.map(resource => resource.table));
        const edges = relations.filter(fk => visible.has(fk.childTable) && visible.has(fk.parentTable));
        get('status').textContent = nodes.length ? `${nodes.length} / ${sorted.length} tables · ${edges.length} FK column pairs` : 'No tables match the current filters.';
        if (selected && !visible.has(selected)) {
            selected = null;
            details.textContent = 'Selected table is hidden by the current filters. Select a visible table.';
        }
        svg.replaceChildren();
        const columns = Math.max(1, Math.ceil(Math.sqrt(nodes.length)));
        const width = Math.max(760, columns * 300 + 80), height = Math.max(540, Math.ceil(nodes.length / columns) * 150 + 80);
        svg.setAttribute('viewBox', `0 0 ${width} ${height}`);
        sizeGraph();
        const defs = shape('defs', {}), marker = shape('marker', {id:'dg-arrow', viewBox:'0 0 10 10', refX:9, refY:5, markerWidth:7, markerHeight:7, orient:'auto-start-reverse'});
        marker.append(shape('path', {d:'M 0 0 L 10 5 L 0 10 z', fill:'#6c757d'})); defs.append(marker);
        const activeMarker = marker.cloneNode(true);
        activeMarker.id = 'dg-arrow-active';
        activeMarker.querySelector('path').setAttribute('fill', '#0d6efd');
        defs.append(activeMarker); svg.append(defs);
        const positions = new Map(nodes.map((resource, i) => [resource.table, {x:50 + (i % columns) * 300, y:50 + Math.floor(i / columns) * 150}]));
        const pairs = new Map();
        edges.forEach(fk => {
            const key = JSON.stringify([fk.childTable, fk.parentTable].sort());
            if (!pairs.has(key)) pairs.set(key, []);
            pairs.get(key).push(fk);
        });
        pairs.forEach(group => group.forEach((fk, index) => {
            const a = positions.get(fk.childTable), b = positions.get(fk.parentTable);
            const offset = (index - (group.length - 1) / 2) * 18;
            let path;
            if (fk.childTable === fk.parentTable) {
                const loop = 30 + index * 18;
                path = `M ${a.x+180} ${a.y} C ${a.x+260} ${a.y-loop}, ${a.x+260} ${a.y+80+loop}, ${a.x+180} ${a.y+80}`;
            } else {
                const dx = b.x-a.x, dy = b.y-a.y;
                const scale = 1 / Math.max(Math.abs(dx)/120, Math.abs(dy)/40);
                const sx = a.x+120+dx*scale, sy = a.y+40+dy*scale;
                const tx = b.x+120-dx*scale, ty = b.y+40-dy*scale;
                const length = Math.hypot(dx,dy);
                path = `M ${sx} ${sy} Q ${(sx+tx)/2-dy/length*offset} ${(sy+ty)/2+dx/length*offset} ${tx} ${ty}`;
            }
            const edge = shape('path', {'data-child':fk.childTable, 'data-parent':fk.parentTable, d:path, fill:'none', stroke:'#6c757d', 'stroke-width':1.5, 'marker-end':'url(#dg-arrow)'});
            edge.append(shape('title', {}, `${fk.childTable}.${fk.childColumn} → ${fk.parentTable}.${fk.parentColumn} (${fk.constraintName})`)); svg.append(edge);
        }));
        nodes.forEach(resource => {
            const p = positions.get(resource.table);
            const node = shape('g', {'data-table':resource.table, transform:`translate(${p.x},${p.y})`, tabindex:0, role:'button', 'aria-label':resource.table + ', ' + resource.classificationLabel + (isRoot(resource) ? ', Potential Structural Root' : ''), style:'cursor:pointer'});
            node.append(shape('title', {}, resource.table));
            node.append(shape('rect', {'data-selection':'', x:-7, y:-7, width:254, height:94, rx:12, fill:'none', stroke:'var(--bs-body-color, black)', 'stroke-width':2, visibility:'hidden'}));
            node.append(shape('rect', {width:240, height:80, rx:8, fill:'var(--bs-body-bg, white)', stroke:colors[resource.classification] || '#6c757d', 'stroke-width':3, 'stroke-dasharray':isRoot(resource) ? '7 4' : 'none'}));
            const name = resource.table.length > 28 ? resource.table.slice(0,25)+'…' : resource.table;
            node.append(shape('text', {x:12,y:24,fill:'var(--bs-body-color, black)','font-size':14,'font-weight':'bold'}, name));
            node.append(shape('text', {x:12,y:46,fill:'var(--bs-body-color, black)','font-size':12}, resource.classificationLabel));
            if (isRoot(resource)) node.append(shape('text', {x:12,y:65,fill:'var(--bs-body-color, black)','font-size':11}, 'Potential Structural Root'));
            node.addEventListener('click', () => inspect(resource));
            node.addEventListener('keydown', event => { if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); inspect(resource); } });
            svg.append(node);
        });
        highlight();
    }
    ['class', 'focus'].forEach(id => get(id).addEventListener('change', draw));
    get('search').addEventListener('input', draw);
    get('in').addEventListener('click', () => { autoFit = false; zoom = Math.min(3, zoom * 1.25); sizeGraph(); });
    get('out').addEventListener('click', () => { autoFit = false; zoom = Math.max(0.05, zoom / 1.25); sizeGraph(); });
    get('fit').addEventListener('click', () => { autoFit = true; sizeGraph(); });
    document.getElementById('domain-graph-tab')?.addEventListener('shown.bs.tab', sizeGraph);
    new ResizeObserver(sizeGraph).observe(viewport);
    get('reset').addEventListener('click', () => {
        ['class','focus','search'].forEach(id => { get(id).value = ''; });
        autoFit = true; zoom = 1; selected = null;
        details.textContent = 'Select a table to inspect its analysis and declared foreign keys.';
        get('viewport').scrollTo(0,0); draw();
    });
    draw();
});
</script>
