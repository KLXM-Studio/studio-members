<?php
// SPDX-License-Identifier: MIT
// KLXM Studio – Mitgliederbereich. Copyright (C) 2026 KLXM and contributors (see LICENSE)
declare(strict_types=1);

namespace Klxm\Members;

use Core\Http\HttpException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Media;
use Core\RateLimiter;

/**
 * Website: /download/{token} – Dateien eines Download-Links (Links) für Personen ohne Konto. Keine Sitzung, kein Konto:
 * der Token ist die Berechtigung; die Bestätigung des Nutzungshinweises steht in einem signierten Cookie nur für diesen Pfad.
 * Unbekannte Tokens → 404 (mit Mengenbegrenzung je IP), abgelaufen/widerrufen → 410. Antworten privat, noindex, ohne Referrer.
 */
final class LinkSiteController
{
    private const BAD_MAX = 30;
    private const BAD_WINDOW = 600;

    private function link(Request $r, string $token): array
    {
        if (!Links::on()) throw new HttpException(404);
        Members::useLang($r);
        $limiter = new RateLimiter(app()->db);
        $key = 'members:link-bad:' . hash_hmac('sha256', $r->ip(), app()->key());
        if ($limiter->tooMany($key, self::BAD_MAX, self::BAD_WINDOW)) throw new HttpException(429);
        $l = Links::byToken($token);
        if (!$l) {
            $limiter->hit($key);
            throw new HttpException(404);
        }
        return $l;
    }

    private function gone(array $l): ?Response
    {
        $s = Links::state($l);
        if ($s === 'active') return null;
        return $this->private((new SiteController())->message(lt('Link nicht mehr gültig'),
            $s === 'revoked' ? lt('Dieser Download-Link wurde zurückgezogen. Bitte wenden Sie sich an die Person, die ihn Ihnen geschickt hat.')
                : lt('Dieser Download-Link ist abgelaufen. Bitte wenden Sie sich an die Person, die ihn Ihnen geschickt hat.'), 410));
    }

    private function private(Response $res): Response
    {
        return $res->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Referrer-Policy', 'no-referrer');
    }

    // ------------------------------------------------------------------ Nutzungshinweis

    private static function termsCookie(array $l): string
    {
        return 'mbl_' . (int) $l['id'];
    }

    private static function termsValue(array $l): string
    {
        return substr(hash_hmac('sha256', 'members-link-terms|' . site()->key . '|' . (int) $l['id'] . '|' . $l['salt'] . '|' . sha1((string) $l['terms']), app()->key()), 0, 32);
    }

    private function termsOk(Request $r, array $l): bool
    {
        if (!(int) $l['terms_required']) return true;
        $v = (string) ($_COOKIE[self::termsCookie($l)] ?? '');
        return $v !== '' && hash_equals(self::termsValue($l), $v);
    }

    // ------------------------------------------------------------------ Seite

    public function show(Request $r, string $token): Response
    {
        $l = $this->link($r, $token);
        if ($res = $this->gone($l)) return $res;
        Links::markOpened($l);
        $items = Links::items($l);
        $ok = $this->termsOk($r, $l);
        $files = [];
        foreach ($items as $i => $it) {
            $m = $it['media'];
            if (!$m) continue;
            $files[] = ['n' => $i + 1, 'name' => Links::filename($m), 'title' => Media::displayName($m), 'kind' => Media::kind((string) $m['mime']),
                'size' => (int) ($m['size'] ?? 0), 'credit' => trim((string) ($m['credit'] ?? '')), 'left' => $it['left'],
                'thumb' => self::thumbFile($m) !== null, 'w' => (int) ($m['width'] ?? 0), 'h' => (int) ($m['height'] ?? 0)];
        }
        $zipOk = (int) $l['allow_zip'] && count(array_filter($files, fn($f) => $f['left'] !== 0)) > 1;
        return $this->private((new SiteController())->page('download', ['link' => $l, 'files' => $files, 'termsOk' => $ok, 'zip' => $zipOk,
            'base' => Links::url($l), 'hint' => !empty($r->query['hinweis']), 'expires' => strtotime((string) $l['expires_at'])], (string) $l['title']));
    }

    /** POST /download/{token}/bestaetigen – Nutzungshinweis gelesen (Cookie bis zum Ablauf des Links, nur dieser Pfad) */
    public function confirm(Request $r, string $token): Response
    {
        $l = $this->link($r, $token);
        if ($res = $this->gone($l)) return $res;
        $to = Links::url($l);
        if (empty($r->post['accept'])) return Response::redirect($to . '?hinweis=1', 303);
        setcookie(self::termsCookie($l), self::termsValue($l), ['expires' => (int) strtotime((string) $l['expires_at']), 'path' => $to,
            'secure' => $r->isSecure(), 'httponly' => true, 'samesite' => 'Lax']);
        return Response::redirect($to, 303);
    }

    // ------------------------------------------------------------------ Dateien

    /** Datei Nummer $n (1-basiert) des Links – [ref, media, left] oder 404 */
    private function item(array $l, int $n): array
    {
        $items = Links::items($l);
        $it = $items[$n - 1] ?? null;
        if (!$it || !$it['media']) throw new HttpException(404);
        return $it;
    }

    public function file(Request $r, string $token, string $n): Response
    {
        $l = $this->link($r, $token);
        if ($res = $this->gone($l)) return $res;
        if (!$this->termsOk($r, $l)) return Response::redirect(Links::url($l), 303);
        $it = $this->item($l, (int) $n);
        if ($it['left'] === 0) {
            return $this->private((new SiteController())->message(lt('Download nicht mehr möglich'),
                lt('Diese Datei wurde über diesen Link schon so oft geladen, wie vorgesehen.'), 410, [[lt('Zurück zur Übersicht'), Links::url($l)]]));
        }
        // Gezählt wird der erste Abschnitt (fortgesetzte Downloads mit Range ab > 0 nicht doppelt)
        $range = (string) ($r->server['HTTP_RANGE'] ?? '');
        if ($range === '' || preg_match('~^bytes=0-~', $range)) Links::logDownload((int) $l['id'], $it['ref'], false, $r->ip());
        return self::send(Media::path($it['media']), Links::filename($it['media']), $r, true);
    }

    /** Vorschaubild (nur Bilder mit Größen; sonst 404 → Symbol) */
    public function thumb(Request $r, string $token, string $n): Response
    {
        $l = $this->link($r, $token);
        if (Links::state($l) !== 'active') throw new HttpException(410);
        $f = self::thumbFile($this->item($l, (int) $n)['media']);
        if ($f === null) throw new HttpException(404);
        return self::send($f, basename($f), $r, false);
    }

    private static function thumbFile(array $m): ?string
    {
        if (Media::kind((string) $m['mime']) !== 'image' || str_contains((string) $m['mime'], 'svg')) return null;
        $v = json_decode((string) ($m['variants_json'] ?? ''), true) ?: [];
        if (!empty($v['sizes'])) {
            $f = Media::localFile($m, 480, 'webp');
            if (is_file($f)) return $f;
        }
        $orig = Media::path($m);
        return is_file($orig) && filesize($orig) < 1_500_000 ? $orig : null;
    }

    /** Alle noch verfügbaren Dateien als ZIP (ohne Kompression – Bilder/Videos sind schon komprimiert) */
    public function zip(Request $r, string $token): Response
    {
        $l = $this->link($r, $token);
        if ($res = $this->gone($l)) return $res;
        if (!(int) $l['allow_zip'] || !class_exists(\ZipArchive::class)) throw new HttpException(404);
        if (!$this->termsOk($r, $l)) return Response::redirect(Links::url($l), 303);
        $pick = [];
        $total = 0;
        foreach (Links::items($l) as $it) {
            if (!$it['media'] || $it['left'] === 0) continue;
            $path = Media::path($it['media']);
            $total += (int) @filesize($path);
            $pick[] = [$it['ref'], $path, Links::filename($it['media'])];
        }
        if (!$pick) throw new HttpException(404);
        if ($total > Links::ZIP_MAX) {
            return $this->private((new SiteController())->message(lt('Zu groß für ein ZIP'),
                lt('Die Dateien sind zusammen zu groß für einen gemeinsamen Download. Bitte laden Sie sie einzeln.'), 413, [[lt('Zurück zur Übersicht'), Links::url($l)]]));
        }
        $tmp = tempnam(sys_get_temp_dir(), 'mbl');
        if ($tmp === false) throw new HttpException(500);
        $zip = new \ZipArchive();
        if ($zip->open($tmp, \ZipArchive::OVERWRITE) !== true) throw new HttpException(500);
        $used = [];
        foreach ($pick as [$ref, $path, $name]) {
            $base = $name;
            for ($i = 2; isset($used[mb_strtolower($name)]); $i++) {
                $name = preg_replace('~(\.[^.]+)?$~', ' (' . $i . ')$1', $base, 1) ?? $base . $i;
            }
            $used[mb_strtolower($name)] = true;
            $zip->addFile($path, $name);
            $zip->setCompressionName($name, \ZipArchive::CM_STORE);
        }
        $zip->close();
        foreach ($pick as [$ref]) Links::logDownload((int) $l['id'], $ref, true, $r->ip());
        $name = (preg_replace('~[^\pL\pN ._-]+~u', '', (string) $l['title']) ?: 'download') . '.zip';
        try {
            return self::send($tmp, $name, $r, true, 'application/zip');
        } finally {
            @unlink($tmp);
        }
    }

    /**
     * Datei streamen – als Download mit lesbarem Namen (RFC 6266/5987) bzw. als Vorschaubild. Byte-Bereiche für fortgesetzte
     * Downloads großer Dateien. Sandbox-CSP und nosniff wie bei geschützten Medien.
     */
    public static function send(string $file, string $name, Request $r, bool $attachment, ?string $mime = null): Response
    {
        if (!is_file($file)) throw new HttpException(404);
        $mime ??= (string) ((new \finfo(FILEINFO_MIME_TYPE))->file($file) ?: 'application/octet-stream');
        $size = (int) filesize($file);
        $start = 0;
        $end = $size - 1;
        $status = 200;
        $range = (string) ($r->server['HTTP_RANGE'] ?? '');
        if ($attachment && $range !== '' && preg_match('~^bytes=(\d*)-(\d*)$~', $range, $m) && ($m[1] !== '' || $m[2] !== '')) {
            if ($m[1] === '') { $start = max(0, $size - (int) $m[2]); }
            else { $start = (int) $m[1]; if ($m[2] !== '') $end = min($end, (int) $m[2]); }
            if ($start > $end || $start >= $size) return (new Response('', 416))->header('Content-Range', 'bytes */' . $size);
            $status = 206;
        }
        while (ob_get_level()) ob_end_clean();
        http_response_code($status);
        header('Content-Type: ' . ($attachment ? ($mime === 'application/zip' ? $mime : 'application/octet-stream') : $mime));
        header('Content-Length: ' . ($end - $start + 1));
        header('Accept-Ranges: ' . ($attachment ? 'bytes' : 'none'));
        if ($status === 206) header("Content-Range: bytes $start-$end/$size");
        $ascii = preg_replace('~[^A-Za-z0-9._ -]+~', '_', $name) ?: 'datei';
        header('Content-Disposition: ' . ($attachment ? 'attachment' : 'inline') . '; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($name));
        header('Cache-Control: private, ' . ($attachment ? 'no-store' : 'max-age=300'));
        header('X-Content-Type-Options: nosniff');
        header('X-Robots-Tag: noindex, nofollow');
        header('Referrer-Policy: no-referrer');
        header('Cross-Origin-Resource-Policy: same-origin');
        header("Content-Security-Policy: default-src 'none'; img-src 'self'; sandbox");
        $h = fopen($file, 'rb');
        if ($h) {
            fseek($h, $start);
            $left = $end - $start + 1;
            while ($left > 0 && !feof($h)) {
                $chunk = fread($h, min(65536, $left));
                if ($chunk === false) break;
                echo $chunk;
                $left -= strlen($chunk);
                if (connection_aborted()) break;
            }
            fclose($h);
        }
        return Response::alreadySent();
    }
}
