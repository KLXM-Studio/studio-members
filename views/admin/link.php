<?php
/**
 * Download-Link anlegen bzw. bearbeiten, mit Link, Aktionen und Abrufen.
 * @var ?array $link  @var array $v  @var array $files  @var array $errors  @var array $flash  @var array $log  @var int $visitors  @var int $total
 */
use Klxm\Members\Links;
$isNew = $link === null;
$state = $isNew ? '' : Links::state($link);
$action = $isNew ? '/admin/download-links' : '/admin/download-links/' . (int) $link['id'];
$err = fn(string $k) => isset($errors[$k]) ? '<p class="f-error" id="mbl-' . e($k) . '-err">' . e($errors[$k]) . '</p>' : '';
$inv = fn(string $k) => isset($errors[$k]) ? ' aria-invalid="true" aria-describedby="mbl-' . e($k) . '-err"' : '';
$names = [];
foreach ($files as $f) $names[$f['ref']] = $f['name'];
$fmt = fmt();
$log ??= [];
?>
<header class="adm-head">
  <div><p class="adm-eyebrow"><a href="<?= e(url('/admin/media')) ?>"><?= e(__('Mediathek')) ?></a> · <a href="<?= e(url('/admin/download-links')) ?>"><?= e(__('Download-Links')) ?></a></p>
    <h1><?= e($isNew ? __('Neuer Download-Link') : $link['title']) ?></h1>
    <?php if (!$isNew): ?><p class="rv-head__sum"><span class="adm-badge mb-ls mb-ls--<?= e($state) ?>"><?= e(Links::stateLabel($state)) ?></span></p><?php endif; ?></div>
</header>

<div class="mbl-layout">
<form class="mbl-main" method="post" action="<?= e(url($action)) ?>" id="mbl-form" novalidate>
  <?= csrf_field() ?>
  <section class="adm-card" aria-labelledby="mbl-files-h">
    <div class="mbl-files__head"><h2 id="mbl-files-h"><?= e(__('Dateien')) ?> <span class="adm-count" data-mbl-count><?= count($files) ?></span></h2>
      <button type="button" class="adm-btn adm-btn--small" data-mbl-pick><?= icon('plus') ?> <?= e(__('Dateien hinzufügen')) ?></button></div>
    <?= $err('refs') ?>
    <ul class="mbl-files" role="list" data-mbl-files>
      <?php foreach ($files as $f): ?>
      <li class="mbl-file<?= $f['ok'] ? '' : ' mbl-file--gone' ?>">
        <input type="hidden" name="refs[]" value="<?= e($f['ref']) ?>">
        <span class="mbl-file__thumb" aria-hidden="true"><?php if ($f['thumb']): ?><img src="<?= e($f['thumb']) ?>" alt="" loading="lazy"><?php else: ?><?= e(strtoupper((string) pathinfo($f['file'], PATHINFO_EXTENSION)) ?: '–') ?><?php endif; ?></span>
        <span class="mbl-file__info"><strong><?= e($f['name']) ?></strong>
          <span class="adm-muted"><?= e($f['file']) ?><?= $f['size'] ? ' · ' . e($fmt->bytes($f['size'])) : '' ?><?= $f['pool'] !== '' ? ' · ' . e(__('Pool {pool}', ['pool' => $f['pool']])) : '' ?></span>
          <?php if ($f['rights']): ?><span class="mbl-warn"><?= icon('warning') ?> <?= e(__('Nutzungsrechte bis {date} – abgelaufen', ['date' => $fmt->date($f['rights'])])) ?></span><?php endif; ?></span>
        <?php if (!$isNew): ?><span class="mbl-file__n" title="<?= e(__('Downloads')) ?>"><?= (int) $f['downloads'] ?><?= $f['left'] !== null ? ' / ' . (int) $link['max_downloads'] : '' ?></span><?php endif; ?>
        <button type="button" class="adm-btn adm-btn--small adm-btn--ghost" data-mbl-remove><?= icon('x') ?><span class="adm-sr"><?= e(__('Entfernen: {name}', ['name' => $f['name']])) ?></span></button>
      </li>
      <?php endforeach; ?>
    </ul>
    <p class="adm-muted" data-mbl-empty<?= $files ? ' hidden' : '' ?>><?= e(__('Noch keine Dateien – „Dateien hinzufügen“ öffnet die Mediathek.')) ?></p>
  </section>

  <section class="adm-card" aria-labelledby="mbl-who-h">
    <h2 id="mbl-who-h"><?= e(__('Angaben')) ?></h2>
    <div class="adm-fields">
      <div class="f"><label for="mbl-title"><?= e(__('Titel')) ?> <span aria-hidden="true">*</span></label>
        <input id="mbl-title" name="title" maxlength="191" required value="<?= e($v['title']) ?>" placeholder="<?= e(__('z. B. Pressefotos Sommerfest')) ?>"<?= $inv('title') ?>><?= $err('title') ?>
        <p class="f-help"><?= e(__('Sehen die Empfänger als Überschrift.')) ?></p></div>
      <div class="f f--half"><label for="mbl-rn"><?= e(__('Empfänger (Name)')) ?></label><input id="mbl-rn" name="recipient_name" maxlength="120" value="<?= e($v['recipient_name']) ?>"></div>
      <div class="f f--half"><label for="mbl-re"><?= e(__('E-Mail-Adresse')) ?></label><input id="mbl-re" name="recipient_email" type="email" maxlength="191" value="<?= e($v['recipient_email']) ?>"<?= $inv('recipient_email') ?>><?= $err('recipient_email') ?></div>
      <div class="f"><label for="mbl-msg"><?= e(__('Nachricht')) ?></label><textarea id="mbl-msg" name="message" rows="3" maxlength="4000"><?= e($v['message']) ?></textarea>
        <p class="f-help"><?= e(__('Steht auf der Download-Seite und in der E-Mail.')) ?></p></div>
    </div>
  </section>

  <section class="adm-card" aria-labelledby="mbl-rules-h">
    <h2 id="mbl-rules-h"><?= e(__('Regeln')) ?></h2>
    <div class="adm-fields">
      <div class="f f--half"><label for="mbl-exp"><?= e(__('Gültig bis')) ?> <span aria-hidden="true">*</span></label>
        <input id="mbl-exp" name="expires" type="date" required value="<?= e($v['expires']) ?>" min="<?= e(date('Y-m-d')) ?>" max="<?= e(date('Y-m-d', time() + 86400 * Links::MAX_DAYS)) ?>"<?= $inv('expires') ?>><?= $err('expires') ?></div>
      <div class="f f--half"><label for="mbl-max"><?= e(__('Downloads je Datei')) ?></label>
        <input id="mbl-max" name="max_downloads" type="number" min="0" max="10000" step="1" value="<?= (int) $v['max_downloads'] ?>" aria-describedby="mbl-max-h">
        <p class="f-help" id="mbl-max-h"><?= e(__('0 = unbegrenzt. Danach ist die Datei über diesen Link nicht mehr erhältlich.')) ?></p></div>
      <div class="f"><label class="f-check"><input type="checkbox" name="allow_zip" value="1"<?= !empty($v['allow_zip']) ? ' checked' : '' ?>> <span><?= e(__('Alle Dateien als ZIP anbieten')) ?></span></label></div>
      <div class="f"><label for="mbl-terms"><?= e(__('Nutzungshinweis')) ?></label><textarea id="mbl-terms" name="terms" rows="3" maxlength="4000" placeholder="<?= e(__('z. B. Nur für die Berichterstattung über … – Nachweis: Foto: Name')) ?>"><?= e($v['terms']) ?></textarea>
        <label class="f-check"><input type="checkbox" name="terms_required" value="1"<?= !empty($v['terms_required']) ? ' checked' : '' ?>> <span><?= e(__('Vor dem Download bestätigen lassen')) ?></span></label></div>
    </div>
  </section>

  <div class="mbl-save">
    <?php if ($isNew): ?><label class="f-check"><input type="checkbox" name="send" value="1" checked> <span><?= e(__('Link gleich per E-Mail senden (wenn eine Adresse eingetragen ist)')) ?></span></label><?php endif; ?>
    <button class="adm-btn adm-btn--primary" type="submit"><?= e($isNew ? __('Download-Link anlegen') : __('Speichern')) ?></button>
  </div>
</form>

<?php if (!$isNew): $url = abs_url(Links::url($link)); ?>
<aside class="mbl-side">
  <section class="adm-card" aria-labelledby="mbl-link-h">
    <h2 id="mbl-link-h"><?= e(__('Link')) ?></h2>
    <div class="mbl-url"><input id="mbl-url" type="text" readonly value="<?= e($url) ?>" aria-label="<?= e(__('Link')) ?>"<?= $state !== 'active' ? ' disabled' : '' ?>>
      <button type="button" class="adm-btn adm-btn--small" data-mbl-copy="mbl-url"<?= $state !== 'active' ? ' disabled' : '' ?>><?= icon('copy') ?> <?= e(__('Kopieren')) ?></button></div>
    <div class="adm-row">
      <?php if ($state === 'active'): ?><a class="adm-btn adm-btn--small adm-btn--ghost" href="<?= e($url) ?>" target="_blank" rel="noopener"><?= e(__('Wie Empfänger ansehen')) ?> ↗</a><?php endif; ?>
    </div>
    <dl class="adm-dl">
      <dt><?= e(__('Geöffnet')) ?></dt><dd><?= $link['opened_at'] ? e($fmt->datetime((string) $link['opened_at'])) : e(__('noch nicht')) ?></dd>
      <dt><?= e(__('Downloads')) ?></dt><dd><?= (int) $total ?><?= $visitors ? ' · ' . e(__('von {n} Anschlüssen', ['n' => $visitors])) : '' ?></dd>
      <dt><?= e(__('E-Mail')) ?></dt><dd><?= $link['mailed_at'] ? e(__('gesendet {when}', ['when' => $fmt->datetime((string) $link['mailed_at'])])) : e(__('nicht gesendet')) ?></dd>
    </dl>
  </section>

  <section class="adm-card mbl-actions" aria-labelledby="mbl-act-h">
    <h2 id="mbl-act-h"><?= e(__('Aktionen')) ?></h2>
    <?php if ($state === 'active' && $link['recipient_email'] !== ''): ?>
    <form method="post" action="<?= e(url($action . '/senden')) ?>"><?= csrf_field() ?><button class="adm-btn adm-btn--block"><?= icon('paper-plane-tilt') ?> <?= e($link['mailed_at'] ? __('E-Mail erneut senden') : __('Per E-Mail senden')) ?></button></form>
    <?php endif; ?>
    <?php if ($state === 'active'): ?>
    <form method="post" action="<?= e(url($action . '/widerrufen')) ?>" data-confirm="<?= e(__('Link widerrufen? Er funktioniert danach sofort nicht mehr.')) ?>"><?= csrf_field() ?><button class="adm-btn adm-btn--block"><?= e(__('Widerrufen')) ?></button></form>
    <form method="post" action="<?= e(url($action . '/neuer-link')) ?>" data-confirm="<?= e(__('Neuen Link erzeugen? Der bisherige Link funktioniert danach nicht mehr.')) ?>"><?= csrf_field() ?><button class="adm-btn adm-btn--block adm-btn--ghost"><?= e(__('Neuen Link erzeugen')) ?></button></form>
    <?php else: ?>
    <form method="post" action="<?= e(url($action . '/reaktivieren')) ?>"><?= csrf_field() ?><button class="adm-btn adm-btn--block"><?= e(__('Wieder aktivieren')) ?></button></form>
    <?php endif; ?>
    <form method="post" action="<?= e(url($action . '/loeschen')) ?>" data-confirm="<?= e(__('„{title}“ mit allen Abrufen löschen? Die Dateien bleiben in der Mediathek.', ['title' => $link['title']])) ?>"><?= csrf_field() ?><button class="adm-btn adm-btn--danger-text adm-btn--block"><?= e(__('Löschen')) ?></button></form>
  </section>

  <section class="adm-card" aria-labelledby="mbl-log-h">
    <h2 id="mbl-log-h"><?= e(__('Letzte Abrufe')) ?></h2>
    <?php if ($log): ?>
    <ul class="mbl-log" role="list">
      <?php foreach ($log as $d): ?><li><span><?= e($names[$d['ref']] ?? __('Datei nicht mehr vorhanden')) ?><?= (int) $d['zip'] ? ' <span class="adm-muted">(ZIP)</span>' : '' ?></span><span class="adm-muted"><?= e($fmt->datetime((string) $d['created_at'])) ?></span></li><?php endforeach; ?>
    </ul>
    <?php else: ?><p class="adm-muted"><?= e(__('Noch keine Downloads.')) ?></p><?php endif; ?>
  </section>
</aside>
<?php endif; ?>
</div>
