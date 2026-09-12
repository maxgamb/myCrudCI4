<?php
$automatic = $resource['automatic'] ?? $resource;
$confirmed = ($resource['classificationSource'] ?? '') === 'confirmed';
$labels = ['master'=>'Master resource', 'transactional'=>'Transactional resource', 'dependent'=>'Dependent resource', 'lookup'=>'Lookup / reference', 'pivot'=>'Pivot / relation'];
?>
<div class="border rounded p-2 mb-3 small">
    <div><strong><?= $confirmed ? 'Confirmed by you' : 'Automatic proposal' ?></strong>
        <?php if ($confirmed): ?>: <?= esc($resource['classificationLabel']) ?><?php endif; ?>
    </div>
    <div>Automatic: <?= esc($automatic['classificationLabel']) ?> · <?= esc(strtoupper($automatic['confidence'])) ?> confidence</div>
    <?php foreach ($resource['alternatives'] ?? [] as $alternative): ?>
        <div class="text-muted">Close alternative: <?= esc($alternative['label']) ?> (<?= (int) $alternative['score'] ?> points)</div>
    <?php endforeach; ?>
    <?php if ($automatic['classification'] !== 'view'): ?>
        <form method="post" action="<?= site_url('mycrud/tools/domain/role') ?>" class="mt-2">
            <?= csrf_field() ?>
            <input type="hidden" name="table" value="<?= esc($resource['table'], 'attr') ?>">
            <input type="hidden" name="scope" value="<?= esc($scope, 'attr') ?>">
            <label class="form-label" for="role-<?= esc($resource['table'], 'attr') ?>">Role to use</label>
            <div class="d-flex gap-2">
                <select class="form-select form-select-sm" name="role" id="role-<?= esc($resource['table'], 'attr') ?>">
                    <option value="automatic" <?= !$confirmed ? 'selected' : '' ?>>Automatic (no confirmation)</option>
                    <?php foreach ($labels as $value=>$label): ?>
                        <option value="<?= esc($value) ?>" <?= $confirmed && $resource['classification'] === $value ? 'selected' : '' ?>><?= esc($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <button class="btn btn-sm btn-primary" type="submit">Save choice</button>
            </div>
            <div class="text-muted mt-1">Saved for this database. Choose Automatic to remove your confirmation. Root candidacy remains a structural estimate.</div>
        </form>
    <?php endif; ?>
</div>
