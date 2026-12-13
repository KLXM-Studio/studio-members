<?php
/** Download-Links: Liste mit Filter, Vorgaben. @var array $links  @var array $all  @var string $filter  @var array $flash  @var array $defaults */
use Klxm\Members\Links;
$count = fn(string $s) => count(array_filter($all, fn($l) => $l['state'] === $s));
?>
<header class="adm-head">
  <div><p class="adm-eyebrow"><a href="<?= e(url('/admin/media')) ?>"><?= e(__('Mediathek')) ?></a></p><h1><?= e(__('Download-Links')) ?></h1>
    <p class="adm-muted"><?= e(__('Dateien aus der Mediathek per Link weitergeben – an Presse, Partner oder Kunden, ohne Konto und mit Ablaufdatum.')) ?></p></div>
  <div class="adm-head__actions"><a class="adm-btn adm-btn--primary" href="<?= e(url('/admin/download-links/neu')) ?>"><?= icon('plus') ?> <?= e(__('Neuer Download-Link')) ?></a></div>
</header>

<nav class="mb-adm-tabs" aria-label="<?= e(__('Zustand')) ?>">
  <?php foreach (['' => [__('Alle'), count($all)], 'active' => [__('Aktiv'), $count('active')], 'expired' => [__('Abgelaufen'), $count('expired')], 'revoked' => [__('Widerrufen'), $count('revoked')]] as $k => [$label, $n]): ?>
  <a href="<?= e(url('/admin/download-links' . ($k !== '' ? '?zustand=' . $k : ''))) ?>"<?= $k === $filter ? ' aria-current="page"' : '' ?>><?= e($label) ?> <span class="adm-count"><?= (int) $n ?></span></a>
  <?php endforeach; ?>
</nav>

<?php if ($links): ?>
<div class="adm-card mb-adm-tablewrap">
<table class="adm-table">
  <thead><tr><th scope="col"><?= e(__('Titel')) ?></th><th scope="col"><?= e(__('Empfänger')) ?></th><th scope="col"><?= e(__('Dateien')) ?></th><th scope="col"><?= e(__('Downloads')) ?></th><th scope="col"><?= e(__('Gültig bis')) ?></th><th scope="col"><?= e(__('Zustand')) ?></th></tr></thead>
  <tbody>
  <?php foreach ($links as $l): ?>
    <tr>
      <td><a href="<?= e(url('/admin/download-links/' . (int) $l['id'])) ?>"><strong><?= e($l['title']) ?></strong></a><br><span class="adm-muted"><?= e(fmt()->date((string) $l['created_at'])) ?></span></td>
      <td><?= e(trim((string) $l['recipient_name']) ?: ($l['recipient_email'] ?: '–')) ?><?php if ($l['recipient_name'] && $l['recipient_email']): ?><br><span class="adm-muted"><?= e($l['recipient_email']) ?></span><?php endif; ?></td>
      <td><?= (int) $l['items'] ?></td>
      <td><?= (int) $l['downloads'] ?><?php if (!$l['opened_at']): ?><br><span class="adm-muted"><?= e(__('noch nicht geöffnet')) ?></span><?php endif; ?></td>
      <td><?= e(fmt()->date((string) $l['expires_at'])) ?></td>
      <td><span class="adm-badge mb-ls mb-ls--<?= e($l['state']) ?>"><?= e(Links::stateLabel($l['state'])) ?></span></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php else: ?>
<div class="adm-card mb-adm-empty">
  <p><?= e($filter !== '' ? __('Keine Download-Links in diesem Zustand.') : __('Noch keine Download-Links.')) ?></p>
  <p class="adm-muted"><?= e(__('Am schnellsten geht es in der Mediathek: Dateien auswählen, dann rechts „Download-Link erstellen“ – oder per Rechtsklick.')) ?></p>
  <p><a class="adm-btn" href="<?= e(url('/admin/media')) ?>"><?= icon('image') ?> <?= e(__('Zur Mediathek')) ?></a></p>
</div>
<?php endif; ?>

<details class="adm-card mbl-defaults">
  <summary><?= icon('gear-six') ?> <?= e(__('Vorgaben für neue Links')) ?></summary>
  <form method="post" action="<?= e(url('/admin/download-links/vorgaben')) ?>">
    <?= csrf_field() ?>
    <div class="adm-fields">
      <div class="f f--half"><label for="mbl-days"><?= e(__('Gültig (Tage)')) ?></label><input id="mbl-days" name="days" type="number" min="1" max="<?= Links::MAX_DAYS ?>" value="<?= (int) $defaults['days'] ?>"></div>
      <div class="f"><label for="mbl-dterms"><?= e(__('Nutzungshinweis')) ?></label><textarea id="mbl-dterms" name="terms" rows="3" maxlength="4000" aria-describedby="mbl-dterms-h"><?= e($defaults['terms']) ?></textarea>
        <p class="f-help" id="mbl-dterms-h"><?= e(__('Steht in jedem neuen Link und lässt sich dort ändern – z. B. erlaubte Nutzung und Bildnachweis.')) ?></p>
        <label class="f-check"><input type="checkbox" name="terms_required" value="1"<?= $defaults['terms_required'] ? ' checked' : '' ?>> <span><?= e(__('Vor dem Download bestätigen lassen')) ?></span></label></div>
    </div>
    <button class="adm-btn"><?= e(__('Vorgaben speichern')) ?></button>
  </form>
</details>
