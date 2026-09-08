<?php
// Run with: php -d max_input_vars=1000 -S 127.0.0.1:8765 -t tests/MyCrud/fixtures
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require dirname(__DIR__, 3) . '/app/Libraries/MyCrud/Core/BuilderRequestPayload.php';
    $data = \App\Libraries\MyCrud\Core\BuilderRequestPayload::decode($_POST);
    $ok = count($data['label'] ?? []) === 300
        && ($data['label']['column_299'] ?? '') === 'Last 299'
        && ($data['attrVal']['column_299']['placeholder'] ?? '') === 'Hint 299'
        && ($data['ui']['column_299'] ?? []) === ['', 'form']
        && !isset($data['ignored'])
        && ($data['force'] ?? '') === '1'
        && ($_POST['csrf_test'] ?? '') === 'token'
        && count($_POST) === 3;
    echo $ok ? 'PASS: 300 fields saved through real POST with max_input_vars=1000' : 'FAIL: truncated or changed payload';
    exit;
}
?>
<!doctype html><html><meta charset="utf-8"><body>
<form id="builderForm" data-csrf-name="csrf_test" method="post" target="response">
<input name="builderPayloadVersion" value="1" type="hidden">
<input name="table" value="wide_table" type="hidden">
<input name="csrf_test" value="token" type="hidden">
<?php for ($i = 0; $i < 300; $i++): ?>
<input name="label[column_<?= $i ?>]" value="Last <?= $i ?>">
<input name="inputType[column_<?= $i ?>]" value="text">
<input name="attrVal[column_<?= $i ?>][placeholder]" value="Hint <?= $i ?>">
<input name="ui[column_<?= $i ?>][]" value="" type="hidden">
<input name="ui[column_<?= $i ?>][]" value="form" type="checkbox" checked>
<?php endfor ?>
<input name="ignored" value="disabled" disabled>
<button id="save" name="force" value="1">Save</button>
</form><iframe name="response" id="response"></iframe><pre id="result">RUNNING</pre>
<?php include dirname(__DIR__, 3) . '/app/Views/mycrud/builder_payload.php'; ?>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('builderForm');
    const first = new FormData(form), second = new FormData(form);
    if (first.get('builderConfigJson') !== second.get('builderConfigJson') || form.querySelector('[name="label[column_299]"]').disabled) throw Error('Repeated submission changed controls');
    document.getElementById('response').addEventListener('load', event => {
        document.getElementById('result').textContent = event.target.contentDocument.body.textContent;
    });
    form.requestSubmit(document.getElementById('save'));
});
</script></body></html>
