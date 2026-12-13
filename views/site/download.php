<?php
/**
 * Download-Link (Links): Dateien für Personen ohne Konto.
 * @var array $link  @var list<array> $files  @var bool $termsOk  @var bool $zip  @var string $base  @var int $expires  @var bool $hint
 */
$fmt = \Core\Format::for();
$fmtSize = fn(int $b): string => $fmt->bytes($b);
$kinds = ['image' => lt('Bild'), 'video' => lt('Video'), 'audio' => lt('Audio'), 'pdf' => 'PDF', 'document' => lt('Dokument')];
$total = array_sum(array_column($files, 'size'));
$who = trim((string) $link['recipient_name']);
?>
<div class="mb-card mb-card--wide mb-get">
  <header class="mb-get__head">
    <p class="mb-eyebrow"><?= e(lt('Dateien zum Herunterladen')) ?> · <?= e(site_name()) ?></p>
    <h1 class="mb-title"><?= e($link['title']) ?></h1>
    <?php if ($who !== ''): ?><p class="mb-lead"><?= e(lt('Für {name}', ['name' => $who])) ?></p><?php endif; ?>
    <p class="mb-hint"><?= e(lt('{n} Dateien, zusammen {size}', ['n' => count($files), 'size' => $fmtSize($total)])) ?> · <?= e(lt('Link gültig bis {date}', ['date' => $fmt->date($expires, 'long')])) ?></p>
  </header>

  <?php if (trim((string) $link['message']) !== ''): ?>
  <div class="mb-get__msg"><?php foreach (preg_split('~\R{2,}~', trim((string) $link['message'])) ?: [] as $para): ?><p><?= nl2br(e($para)) ?></p><?php endforeach; ?></div>
  <?php endif; ?>

  <?php if (!$termsOk): ?>
  <form class="mb-get__terms mb-form" method="post" action="<?= e($base . '/bestaetigen') ?>">
    <h2 class="mb-get__h"><?= e(lt('Nutzungshinweis')) ?></h2>
    <div class="mb-get__termstext"><?php foreach (preg_split('~\R{2,}~', trim((string) $link['terms'])) ?: [] as $para): ?><p><?= nl2br(e($para)) ?></p><?php endforeach; ?></div>
    <?php if (!empty($hint)): ?><p class="mb-note mb-note--error" role="alert"><?= e(lt('Bitte bestätigen Sie den Nutzungshinweis.')) ?></p><?php endif; ?>
    <label class="mb-check"><input type="checkbox" name="accept" value="1" required> <span><?= e(lt('Ich habe den Hinweis gelesen und halte mich daran.')) ?></span></label>
    <div><button class="btn btn--primary" type="submit"><?= e(lt('Weiter zu den Dateien')) ?></button></div>
  </form>
  <?php else: ?>

  <?php if ($zip): ?>
  <div class="mb-get__all"><a class="btn btn--primary" href="<?= e($base . '/alle.zip') ?>" download><?= e(lt('Alle Dateien als ZIP laden')) ?></a></div>
  <?php endif; ?>

  <ul class="mb-get__list" role="list">
    <?php foreach ($files as $f): ?>
    <li class="mb-get__item">
      <span class="mb-get__thumb<?= $f['thumb'] ? '' : ' mb-get__thumb--' . e($f['kind']) ?>" aria-hidden="true">
        <?php if ($f['thumb']): ?><img src="<?= e($base . '/vorschau/' . $f['n']) ?>" alt="" loading="lazy" decoding="async"<?= $f['w'] && $f['h'] ? ' width="' . (int) $f['w'] . '" height="' . (int) $f['h'] . '"' : '' ?>>
        <?php else: ?><span><?= e(strtoupper((string) pathinfo($f['name'], PATHINFO_EXTENSION)) ?: '?') ?></span><?php endif; ?>
      </span>
      <span class="mb-get__info">
        <span class="mb-get__name"><?= e($f['title']) ?></span>
        <span class="mb-get__meta"><?= e($kinds[$f['kind']] ?? lt('Datei')) ?> · <?= e($fmtSize($f['size'])) ?><?= $f['w'] && $f['h'] ? ' · ' . (int) $f['w'] . ' × ' . (int) $f['h'] . ' px' : '' ?><?php if ($f['left'] !== null && $f['left'] > 0): ?> · <?= e($f['left'] === 1 ? lt('noch 1 Download') : lt('noch {n} Downloads', ['n' => $f['left']])) ?><?php endif; ?></span>
        <?php if ($f['credit'] !== ''): ?><span class="mb-get__credit"><?= e(lt('Nachweis: {credit}', ['credit' => $f['credit']])) ?></span><?php endif; ?>
      </span>
      <?php if ($f['left'] === 0): ?>
      <span class="mb-get__gone"><?= e(lt('Nicht mehr verfügbar')) ?></span>
      <?php else: ?>
      <a class="btn btn--secondary mb-get__btn" href="<?= e($base . '/datei/' . $f['n']) ?>" download><?= e(lt('Herunterladen')) ?><span class="mb-sr">: <?= e($f['name']) ?></span></a>
      <?php endif; ?>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php if (!$files): ?><p class="mb-lead"><?= e(lt('Zu diesem Link gibt es keine Dateien mehr.')) ?></p><?php endif; ?>
  <?php if (trim((string) $link['terms']) !== ''): ?>
  <details class="mb-get__termsread"><summary><?= e(lt('Nutzungshinweis')) ?></summary><?php foreach (preg_split('~\R{2,}~', trim((string) $link['terms'])) ?: [] as $para): ?><p><?= nl2br(e($para)) ?></p><?php endforeach; ?></details>
  <?php endif; ?>
  <?php endif; ?>
</div>
