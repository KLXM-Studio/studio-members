<?php
// SPDX-License-Identifier: MIT
// KLXM Studio – Mitgliederbereich. Copyright (C) 2026 KLXM and contributors (see LICENSE)
declare(strict_types=1);

namespace Klxm\Members;

use Core\Db\Table;
use Core\Media;
use Core\MediaPools;

/**
 * Download-Links: Dateien der Mediathek per geheimem Link an Personen ohne Konto geben (Presse, Partner, Kunden).
 * Funktion „members_links“ (ab Werk aus), Recht „members.links“. Angelegt und verwaltet in der Mediathek bzw. unter
 * Verwaltung → Download-Links; Empfänger öffnen /download/{token}.
 *
 *  members_links            ein Link: Titel, Empfänger (optional), Nachricht, gültig bis, Höchstzahl Downloads je Datei,
 *                           ZIP erlaubt, Nutzungshinweis (optional mit Bestätigung), widerrufen
 *  members_link_items       Dateien eines Links in Reihenfolge – ref 'm:{id}' (Mediathek der Website) oder 'p:{pool}:{id}' (Pool)
 *  members_link_downloads   Protokoll: je Abruf Datei, Zeitpunkt, ZIP ja/nein, IP nur als HMAC
 *
 * Token: {id}-{32 Zeichen HMAC(app_key, Website, id, salt)} – in der Datenbank steht nur das Salz, der Link lässt sich in der
 * Verwaltung jederzeit wieder anzeigen; „Neuen Link erzeugen“ tauscht das Salz (alter Link ungültig). Mitgliedersitzungen und
 * Gast-Links sind getrennt: ein Download-Link legt kein Konto an und öffnet keine Mitglieder- oder Verwaltungssitzung.
 */
final class Links
{
    public const FEATURE = 'members_links';
    public const PERM = 'members.links';
    public const BASE = '/download';
    public const MAX_ITEMS = 200;
    public const MAX_DAYS = 365;
    public const DEFAULT_DAYS = 30;
    /** ZIP nur bis zu dieser Gesamtgröße (Bytes) – größere Sammlungen einzeln laden */
    public const ZIP_MAX = 2 * 1024 * 1024 * 1024;

    /** @return array<string, callable(Table): mixed> */
    public static function tables(): array
    {
        return [
            'members_links' => fn(Table $t) => $t->id()
                ->column('title', 'string', ['length' => 191, 'null' => false])
                ->column('recipient_name', 'string', ['length' => 120, 'default' => ''])
                ->column('recipient_email', 'string', ['length' => 191, 'default' => ''])
                ->column('message', 'text')
                ->column('terms', 'text')
                ->column('terms_required', 'int', ['default' => 0])
                ->column('max_downloads', 'int', ['default' => 0])
                ->column('allow_zip', 'int', ['default' => 1])
                ->column('salt', 'string', ['length' => 32, 'null' => false])
                ->column('expires_at', 'datetime')
                ->column('revoked_at', 'datetime')
                ->column('created_by', 'int', ['default' => 0])
                ->column('created_at', 'datetime')->column('updated_at', 'datetime')
                ->column('mailed_at', 'datetime')->column('opened_at', 'datetime')
                ->index('expires_at'),
            'members_link_items' => fn(Table $t) => $t->id()
                ->column('link_id', 'int', ['null' => false])
                ->column('ref', 'string', ['length' => 120, 'null' => false])
                ->column('sort', 'int', ['default' => 0])
                ->unique(['link_id', 'ref'])->index('ref'),
            'members_link_downloads' => fn(Table $t) => $t->id()
                ->column('link_id', 'int', ['null' => false])
                ->column('ref', 'string', ['length' => 120, 'null' => false])
                ->column('zip', 'int', ['default' => 0])
                ->column('ip_hash', 'string', ['length' => 20, 'default' => ''])
                ->column('created_at', 'datetime')
                ->index(['link_id', 'ref']),
        ];
    }

    private static function db(): \Core\Database
    {
        return app()->db;
    }

    /** Funktion an (Erweiterung aktiv + Funktion „Download-Links“ dieser Website) */
    public static function on(): bool
    {
        return \Core\Extensions::isActive(Members::NAME) && \Core\Features::on(self::FEATURE);
    }

    // ------------------------------------------------------------------ Verweise auf Dateien

    /** Verweis aus der Mediathek: Datei der Website (pool leer) oder eines Pools */
    public static function ref(int $id, ?string $pool = null): string
    {
        return $pool !== null && $pool !== '' ? 'p:' . $pool . ':' . $id : 'm:' . $id;
    }

    /** Gültiger Verweis? (Format, Pool für diese Website freigegeben) */
    public static function validRef(string $ref): bool
    {
        if (preg_match('~^m:(\d{1,10})$~', $ref)) return true;
        return preg_match('~^p:([a-z0-9_-]{1,40}):(\d{1,10})$~', $ref, $m) === 1 && MediaPools::available($m[1]);
    }

    /** Datei zu einem Verweis (mit _pool für Pool-Dateien) – null, wenn gelöscht, im Papierkorb oder Pool nicht mehr freigegeben */
    public static function media(string $ref): ?array
    {
        if (preg_match('~^m:(\d+)$~', $ref, $x)) {
            $m = Media::find((int) $x[1]);
        } elseif (preg_match('~^p:([a-z0-9_-]{1,40}):(\d+)$~', $ref, $x) && MediaPools::available($x[1])) {
            $row = MediaPools::row($x[1], (int) $x[2]);
            $m = $row ? ['_pool' => $x[1], '_pool_id' => (int) $x[2]] + $row : null;
        } else {
            return null;
        }
        if (!$m || !empty($m['deleted_at']) || (string) ($m['file'] ?? '') === '') return null;
        return is_file(Media::path($m)) ? $m : null;
    }

    // ------------------------------------------------------------------ Links

    public static function find(int $id): ?array
    {
        return self::db()->fetch('SELECT * FROM members_links WHERE id = ?', [$id]) ?: null;
    }

    /** @return list<array> mit 'items' (Anzahl), 'downloads', 'state' */
    public static function all(string $filter = ''): array
    {
        $rows = self::db()->fetchAll('SELECT l.*, (SELECT COUNT(*) FROM members_link_items i WHERE i.link_id = l.id) AS items,
            (SELECT COUNT(*) FROM members_link_downloads d WHERE d.link_id = l.id) AS downloads FROM members_links l ORDER BY l.id DESC');
        $out = [];
        foreach ($rows as $l) {
            $l['state'] = self::state($l);
            if ($filter !== '' && $l['state'] !== $filter) continue;
            $out[] = $l;
        }
        return $out;
    }

    /** active | expired | revoked */
    public static function state(array $l): string
    {
        if (!empty($l['revoked_at'])) return 'revoked';
        if (!empty($l['expires_at']) && strtotime((string) $l['expires_at']) < time()) return 'expired';
        return 'active';
    }

    public static function stateLabel(string $s): string
    {
        return match ($s) { 'active' => __('Aktiv'), 'expired' => __('Abgelaufen'), 'revoked' => __('Widerrufen'), default => $s };
    }

    /** Verweise eines Links in Reihenfolge */
    public static function refs(int $id): array
    {
        return array_map(fn($r) => (string) $r['ref'], self::db()->fetchAll('SELECT ref FROM members_link_items WHERE link_id = ? ORDER BY sort, id', [$id]));
    }

    /** Dateien eines Links: [ref, media|null, downloads, left|null] */
    public static function items(array $l): array
    {
        $counts = self::countsByRef((int) $l['id']);
        $max = (int) $l['max_downloads'];
        $out = [];
        foreach (self::refs((int) $l['id']) as $ref) {
            $n = $counts[$ref] ?? 0;
            $out[] = ['ref' => $ref, 'media' => self::media($ref), 'downloads' => $n, 'left' => $max > 0 ? max(0, $max - $n) : null];
        }
        return $out;
    }

    /**
     * Anlegen bzw. ändern. $in: title, recipient_name, recipient_email, message, terms, terms_required, max_downloads, allow_zip,
     * expires (Y-m-d), refs (Liste). Rückgabe: [id, Fehler je Feld]
     *
     * @return array{0: int, 1: array<string, string>}
     */
    public static function save(?int $id, array $in): array
    {
        $errors = [];
        $title = trim(mb_substr((string) ($in['title'] ?? ''), 0, 191));
        if ($title === '') $errors['title'] = __('Bitte einen Titel angeben.');
        $email = mb_strtolower(trim((string) ($in['recipient_email'] ?? '')));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors['recipient_email'] = __('Bitte eine gültige E-Mail-Adresse angeben.');
        $exp = trim((string) ($in['expires'] ?? ''));
        $ts = $exp !== '' && preg_match('~^\d{4}-\d{2}-\d{2}$~', $exp) ? strtotime($exp . ' 23:59:59') : false;
        if ($ts === false) $errors['expires'] = __('Bitte ein Datum angeben, bis zu dem der Link gilt.');
        elseif ($ts < time() && !$id) $errors['expires'] = __('Das Datum liegt in der Vergangenheit.');
        elseif ($ts > time() + 86400 * (self::MAX_DAYS + 1)) $errors['expires'] = __('Höchstens {n} Tage.', ['n' => self::MAX_DAYS]);
        $refs = [];
        foreach ((array) ($in['refs'] ?? []) as $r) {
            $r = (string) $r;
            if (self::validRef($r) && !in_array($r, $refs, true)) $refs[] = $r;
        }
        if (!$refs) $errors['refs'] = __('Bitte mindestens eine Datei wählen.');
        if (count($refs) > self::MAX_ITEMS) $errors['refs'] = __('Höchstens {n} Dateien je Link.', ['n' => self::MAX_ITEMS]);
        if ($errors) return [0, $errors];

        $row = [
            'title' => $title,
            'recipient_name' => trim(mb_substr((string) ($in['recipient_name'] ?? ''), 0, 120)),
            'recipient_email' => $email,
            'message' => trim(mb_substr((string) ($in['message'] ?? ''), 0, 4000)),
            'terms' => trim(mb_substr((string) ($in['terms'] ?? ''), 0, 4000)),
            'terms_required' => !empty($in['terms_required']) && trim((string) ($in['terms'] ?? '')) !== '' ? 1 : 0,
            'max_downloads' => max(0, min(10000, (int) ($in['max_downloads'] ?? 0))),
            'allow_zip' => !empty($in['allow_zip']) ? 1 : 0,
            'expires_at' => date('Y-m-d H:i:s', (int) $ts),
            'updated_at' => now(),
        ];
        $db = self::db();
        $db->transaction(function () use ($db, &$id, $row, $refs): void {
            if ($id) {
                $db->update('members_links', $row, 'id = :id', ['id' => $id]);
                $db->query('DELETE FROM members_link_items WHERE link_id = ?', [$id]);
            } else {
                $id = (int) $db->insert('members_links', $row + ['salt' => bin2hex(random_bytes(16)), 'created_at' => now(),
                    'created_by' => (int) (app()->auth->user()['id'] ?? 0)]);
            }
            foreach ($refs as $i => $ref) $db->insert('members_link_items', ['link_id' => $id, 'ref' => $ref, 'sort' => $i]);
        });
        return [(int) $id, []];
    }

    /** Dateien zu einem bestehenden Link hinzufügen (Mediathek → „Zu Download-Link hinzufügen“) – Anzahl neu */
    public static function addRefs(int $id, array $refs): int
    {
        $have = self::refs($id);
        $n = 0;
        foreach ($refs as $r) {
            $r = (string) $r;
            if (!self::validRef($r) || in_array($r, $have, true) || count($have) >= self::MAX_ITEMS) continue;
            self::db()->insert('members_link_items', ['link_id' => $id, 'ref' => $r, 'sort' => count($have)]);
            $have[] = $r;
            $n++;
        }
        if ($n) self::db()->update('members_links', ['updated_at' => now()], 'id = :id', ['id' => $id]);
        return $n;
    }

    public static function revoke(int $id): void
    {
        self::db()->update('members_links', ['revoked_at' => now(), 'updated_at' => now()], 'id = :id', ['id' => $id]);
    }

    /** Widerruf aufheben, ggf. mit neuem Ablaufdatum */
    public static function reactivate(int $id, ?string $expires = null): void
    {
        $row = ['revoked_at' => null, 'updated_at' => now()];
        if ($expires) $row['expires_at'] = $expires;
        self::db()->update('members_links', $row, 'id = :id', ['id' => $id]);
    }

    /** Neues Salz: bisheriger Link ungültig */
    public static function renew(int $id): void
    {
        self::db()->update('members_links', ['salt' => bin2hex(random_bytes(16)), 'updated_at' => now()], 'id = :id', ['id' => $id]);
    }

    public static function delete(int $id): void
    {
        $db = self::db();
        $db->transaction(function () use ($db, $id): void {
            $db->query('DELETE FROM members_link_downloads WHERE link_id = ?', [$id]);
            $db->query('DELETE FROM members_link_items WHERE link_id = ?', [$id]);
            $db->query('DELETE FROM members_links WHERE id = ?', [$id]);
        });
    }

    public static function markMailed(int $id): void
    {
        self::db()->update('members_links', ['mailed_at' => now()], 'id = :id', ['id' => $id]);
    }

    // ------------------------------------------------------------------ Token

    public static function token(array $l): string
    {
        return (int) $l['id'] . '-' . substr(hash_hmac('sha256', 'members-link|' . site()->key . '|' . (int) $l['id'] . '|' . (string) $l['salt'], app()->key()), 0, 32);
    }

    public static function url(array $l, string $sub = ''): string
    {
        return url(self::BASE . '/' . self::token($l) . ($sub !== '' ? '/' . ltrim($sub, '/') : ''));
    }

    /** Link zu einem Token – null bei unbekannt bzw. falschem Token (Prüfung in konstanter Zeit); Zustand prüft der Aufrufer */
    public static function byToken(string $token): ?array
    {
        if (!preg_match('~^(\d{1,10})-([a-f0-9]{32})$~', $token, $m)) return null;
        $l = self::find((int) $m[1]);
        $expect = $l ? self::token($l) : str_repeat('0', 32);
        return $l && hash_equals($expect, $token) ? $l : null;
    }

    // ------------------------------------------------------------------ Abrufe

    /** @return array<string, int> Downloads je Verweis */
    public static function countsByRef(int $id): array
    {
        $out = [];
        foreach (self::db()->fetchAll('SELECT ref, COUNT(*) AS n FROM members_link_downloads WHERE link_id = ? GROUP BY ref', [$id]) as $r) $out[(string) $r['ref']] = (int) $r['n'];
        return $out;
    }

    public static function logDownload(int $id, string $ref, bool $zip, string $ip): void
    {
        self::db()->insert('members_link_downloads', ['link_id' => $id, 'ref' => $ref, 'zip' => $zip ? 1 : 0,
            'ip_hash' => $ip !== '' ? substr(hash_hmac('sha256', 'members-link-ip|' . $ip, app()->key()), 0, 20) : '', 'created_at' => now()]);
    }

    public static function markOpened(array $l): void
    {
        if (empty($l['opened_at'])) self::db()->update('members_links', ['opened_at' => now()], 'id = :id', ['id' => (int) $l['id']]);
    }

    /** Letzte Abrufe eines Links (Verwaltung) */
    public static function log(int $id, int $limit = 50): array
    {
        return self::db()->fetchAll('SELECT * FROM members_link_downloads WHERE link_id = ? ORDER BY id DESC LIMIT ' . max(1, $limit), [$id]);
    }

    /** Verschiedene Abrufende (nach IP-HMAC) – grobe Zahl, keine Personen */
    public static function visitors(int $id): int
    {
        return (int) self::db()->fetchValue("SELECT COUNT(DISTINCT ip_hash) FROM members_link_downloads WHERE link_id = ? AND ip_hash <> ''", [$id]);
    }

    // ------------------------------------------------------------------ Mediathek

    /**
     * Aktive Links je Verweis (für Markierung und Abschnitt in der Mediathek) – einmal je Anfrage geladen.
     * @return array<string, list<array{id:int, title:string}>>
     */
    public static function activeByRef(): array
    {
        static $map = null;
        if ($map !== null) return $map;
        $map = [];
        try {
            $rows = self::db()->fetchAll('SELECT i.ref, l.id, l.title FROM members_link_items i JOIN members_links l ON l.id = i.link_id
                WHERE l.revoked_at IS NULL AND (l.expires_at IS NULL OR l.expires_at >= ?) ORDER BY l.id DESC', [now()]);
        } catch (\Throwable) {
            return $map;   // Tabellen noch nicht angelegt
        }
        foreach ($rows as $r) $map[(string) $r['ref']][] = ['id' => (int) $r['id'], 'title' => (string) $r['title']];
        return $map;
    }

    /** Aktive Links für die Auswahl „Zu Download-Link hinzufügen“ */
    public static function activeList(): array
    {
        return array_map(fn($l) => ['id' => (int) $l['id'], 'title' => (string) $l['title'], 'items' => (int) $l['items'],
            'expires' => substr((string) $l['expires_at'], 0, 10)], array_slice(self::all('active'), 0, 50));
    }

    /** Angaben eines Links für die Mediathek (Dialog nach dem Anlegen) */
    public static function view(array $l): array
    {
        return ['id' => (int) $l['id'], 'title' => (string) $l['title'], 'url' => abs_url(self::url($l)), 'state' => self::state($l),
            'expires' => substr((string) $l['expires_at'], 0, 10), 'expires_label' => \Core\Format::admin()->date((string) $l['expires_at']), 'edit' => url('/admin/download-links/' . (int) $l['id']),
            'email' => (string) $l['recipient_email'], 'mailed' => !empty($l['mailed_at'])];
    }

    /** Dateiname für den Download: Originalname, sonst Anzeigename + Endung der Datei */
    public static function filename(array $m): string
    {
        $n = trim((string) ($m['original_name'] ?? ''));
        if ($n === '') $n = Media::displayName($m) . '.' . strtolower(pathinfo((string) $m['file'], PATHINFO_EXTENSION));
        $n = preg_replace('~[\x00-\x1f/\\\\:*?"<>|]+~u', '_', $n) ?? 'datei';
        return mb_substr($n, 0, 150) ?: 'datei';
    }
    /** Texte für members-links.js (Mediathek, Seite „Download-Link“) – deutsch als Schlüssel, übersetzt mit __() */
    public static function jsTexts(): array
    {
        $out = [];
        foreach (['Abbrechen','Alle Download-Links','Art','Bitte einen Titel angeben.','Datei: {name}','Die ausgewählten Dateien per Link an Personen ohne Konto weitergeben.','Download-Link bereit','Download-Link erstellen …','Download-Link erstellen','Download-Link für {n} Dateien …','Download-Link','Download-Links','E-Mail-Adresse','Einstellungen und Abrufe','Empfänger (Name)','Entfernen: {name}','Fertig','Gültig bis','Hinzufügen','In einem aktiven Download-Link','In keinem aktiven Download-Link.','Kopieren','Kopiert','Link erstellen','Link gleich per E-Mail senden (wenn eine Adresse eingetragen ist)','Link','Nachricht','Neuer Link','Schon enthalten','Titel','Zu bestehendem Link hinzufügen','gültig bis {date}','z. B. Pressefotos Sommerfest','{n} Dateien ausgewählt','{n} Dateien hinzugefügt','{n} Dateien'] as $k) $out[$k] = __($k);
        return $out;
    }
}
