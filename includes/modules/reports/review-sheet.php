<?php
// The client and reviewer render the very same sheet. No raw ticket data is accepted.
$total = array_sum(array_column($copy['rows'], 'minutes'));
?>
<article class="rw-paper" data-review-sheet>
    <header>
        <div>
            <h2><bdi dir="auto"><?= e($copy['client']) ?></bdi></h2>
            <bdi dir="ltr"><?= e(date('d.m.Y', strtotime($copy['from']))) ?> – <?= e(date('d.m.Y', strtotime($copy['to']))) ?></bdi>
        </div>
        <strong dir="ltr" data-review-total aria-live="polite"><?= e(format_duration_minutes($total)) ?></strong>
    </header>
    <?php foreach ($copy['rows'] as $index => $line): ?>
        <div class="rw-row" data-review-row="<?= $index ?>" data-minutes="<?= $line['minutes'] ?>">
            <?php if ($editable): ?>
                <input hidden type="checkbox" checked aria-labelledby="rw-line-<?= $index ?>">
            <?php endif; ?>
            <time dir="ltr" datetime="<?= e($line['day']) ?>"><?= e(date('d.m.', strtotime($line['day']))) ?></time>
            <div dir="auto" id="rw-line-<?= $index ?>"><?= e($line['text']) ?></div>
            <bdi dir="ltr"><?= e(format_duration_minutes($line['minutes'])) ?></bdi>
        </div>
    <?php endforeach; ?>
</article>
