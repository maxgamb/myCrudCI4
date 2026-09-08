<?php
// Standalone browser regression fixture: no application database or server needed.
function esc(string $value): string { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
$analysis = ['resources' => [], 'rootCandidates' => [], 'relations' => []];
foreach (['master', 'transactional', 'dependent', 'lookup', 'pivot', 'view'] as $role) {
    $analysis['resources'][$role] = ['table' => $role, 'classification' => $role, 'classificationLabel' => ucfirst($role), 'confidence' => 'high', 'rootCandidate' => $role === 'master', 'rootScore' => 11, 'evidence' => ['Evidence <safe>']];
}
foreach ([['transactional', 'master'], ['transactional', 'master'], ['master', 'master'], ['dependent', 'transactional']] as $i => [$child, $parent]) {
    $analysis['relations'][] = ['childTable' => $child, 'parentTable' => $parent, 'childColumn' => 'fk' . $i, 'parentColumn' => 'id', 'constraintName' => 'fk_' . $i, 'deleteRule' => 'RESTRICT', 'updateRule' => 'CASCADE'];
}
?><!doctype html><html lang="en"><meta charset="utf-8"><title>Domain Graph browser regression</title><body><style>#dg-viewport {width:100%; height:400px !important; overflow:auto} #domain-graph-ui {width:900px} #dg-canvas-column.col-lg-8 {width:600px} #dg-canvas-column.col-12 {width:900px} svg {max-width:100%; height:auto}</style>
<div id="resource-master"><div class="collapse" id="original-guidance"><p>Existing guidance</p></div></div>
<?php include dirname(__DIR__, 3) . '/app/Views/mycrud/domain_graph.php'; ?>
<pre id="result">RUNNING</pre>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const result = document.getElementById('result');
    const get = id => document.getElementById('dg-' + id);
    const nodes = () => get('svg').querySelectorAll('[role="button"]');
    const edges = () => get('svg').querySelectorAll('path[marker-end]');
    const assert = (value, message) => { if (!value) throw Error(message); };
    const change = (id, value, type = 'change') => { get(id).value = value; get(id).dispatchEvent(new Event(type)); };
    try {
        assert(get('svg').getBoundingClientRect().width <= get('viewport').clientWidth && get('svg').getBoundingClientRect().height <= get('viewport').clientHeight, 'Initial fit');
        const master = [...nodes()].find(node => node.dataset.table === 'master');
        master.dispatchEvent(new MouseEvent('click', {bubbles:true}));
        assert(master.getAttribute('aria-pressed') === 'true', 'Selected table');
        assert([...nodes()].find(node => node.dataset.table === 'lookup').getAttribute('opacity') === '0.25', 'Unrelated node dimmed');
        assert([...edges()].filter(edge => edge.getAttribute('opacity') === '1').length === 3, 'Only incident FKs highlighted');
        get('in').click(); assert(master.getAttribute('aria-pressed') === 'true' && master.isConnected, 'Zoom preserves selection and keyboard target');
        get('fit').click(); assert(master.getAttribute('aria-pressed') === 'true', 'Fit preserves selection');
        get('viewport').style.width = '300px'; get('fit').click();
        assert(get('svg').getBoundingClientRect().width <= 300, 'Fit narrow viewport');
        get('viewport').style.width = '600px'; get('reset').click();
        assert([...nodes()].every(node => node.getAttribute('opacity') === '1' && node.getAttribute('aria-pressed') === 'false'), 'Reset clears emphasis');
        assert(nodes().length === 6 && edges().length === 4, 'All roles and FK pairs including self/parallel');
        assert(get('svg').textContent.includes('Potential Structural Root'), 'Root outside shortlist');
        change('class', 'lookup'); assert(nodes().length === 1 && edges().length === 0, 'Role and dangling-edge filtering');
        get('reset').click();
        change('search', 'MASTER', 'input'); assert(nodes().length === 1 && edges().length === 1, 'Search and self FK');
        nodes()[0].dispatchEvent(new KeyboardEvent('keydown', {key:'Enter', bubbles:true}));
        assert(get('details').textContent.includes('Existing guidance') && get('details').textContent.includes('Evidence <safe>'), 'Keyboard and existing guidance');
        assert(document.querySelectorAll('#original-guidance').length === 1, 'No duplicate IDs');
        get('reset').click(); change('focus', 'master');
        assert(nodes().length === 2 && edges().length === 3, 'Only direct FK neighbours');
        nodes()[0].dispatchEvent(new MouseEvent('click', {bubbles:true}));
        assert(get('details').textContent.includes('DELETE RESTRICT / UPDATE CASCADE'), 'FK detail rules');
        const renderedWidth = nodes()[0].getBoundingClientRect().width;
        const width = Number(get('svg').getAttribute('width')); get('in').click();
        assert(nodes()[0].getBoundingClientRect().width > renderedWidth * 1.2, 'Zoom visibly enlarges nodes');
        get('out').click();
        assert(Math.abs(nodes()[0].getBoundingClientRect().width - renderedWidth) < 1, 'Zoom out visibly shrinks nodes');
        get('in').click();
        assert(Number(get('svg').getAttribute('width')) > width, 'Zoom');
        change('search', 'missing-table', 'input');
        assert(nodes().length === 0 && edges().length === 0 && get('status').textContent.includes('No tables'), 'Empty results');
        get('reset').click(); assert(nodes().length === 6 && !get('focus').value, 'Reset');
        get('viewport').style.width = '100%'; get('fit').click();
        const beforeClose = nodes()[0].getBoundingClientRect().width;
        get('close-details').click();
        assert(get('panel').hidden, 'Details closed');
        assert(nodes()[0].getBoundingClientRect().width > beforeClose * 1.4, 'Closing panel visibly enlarges nodes even with height-limited fit');
        get('toggle-details').click();
        assert(Math.abs(nodes()[0].getBoundingClientRect().width - beforeClose) < 1, 'Reopening restores scale');
        assert(get('zoom').textContent.endsWith('%'), 'Visible zoom feedback');
        result.textContent = 'PASS: graph interaction regressions';
    } catch (error) { result.textContent = 'FAIL: ' + error.message; throw error; }
});
</script></body></html>
