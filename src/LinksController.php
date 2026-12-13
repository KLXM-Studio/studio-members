<?php
// SPDX-License-Identifier: MIT
// KLXM Studio – Mitgliederbereich. Copyright (C) 2026 KLXM and contributors (see LICENSE)
declare(strict_types=1);

namespace Klxm\Members;

use Core\Http\HttpException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Media;
use Core\Theme;

/**
 * Verwaltung → Download-Links (Recht members.links, Funktion members_links): Liste, Anlegen/Bearbeiten, Versand per E-Mail,
 * Widerrufen, neuer Link, Löschen, Abrufe. Dazu die JSON-Schnittstelle der Mediathek (Dialog „Download-Link erstellen“,
 * „Zu Download-Link hinzufügen“).
 */
final class LinksController extends \Core\Http\Controllers\Admin\AdminController
{
    private const HOME = '/admin/download-links';

    private function guard(Request $r): array
    {
        if (!Links::on()) throw new HttpException(404);
        return $this->auth($r, Links::PERM);
    }

    private function page(string $view, array $vars, string $title, int $status = 200): Response
    {
        $vars += ['errors' => [], 'flash' => app()->session->takeFlash()];
        $content = Theme::capture(dirname(__DIR__) . '/views/admin/' . $view . '.php', $vars);
        $html = Theme::capture(ROOT . '/app/Admin/views/layout.php', $vars + ['content' => $content, 'view' => 'members-links', 'title' => $title,
            'user' => app()->auth->user(), 'css' => []]);
        return self::secure(new Response($html, $status));
    }

    private function to(string $path, string $type, string $msg): Response
    {
        app()->session->flash($type, $msg);
        return Response::redirect(url($path), 303);
    }

    private function load(string $id): array
    {
        return Links::find((int) $id) ?? throw new HttpException(404);
    }

    /** Eingaben aus Formular bzw. JSON */
    private static function input(Request $r): array
    {
        $p = $r->post;
        $refs = $p['refs'] ?? [];
        if (is_string($refs)) $refs = array_filter(explode(',', $refs));
        return ['title' => (string) ($p['title'] ?? ''), 'recipient_name' => (string) ($p['recipient_name'] ?? ''),
            'recipient_email' => (string) ($p['recipient_email'] ?? ''), 'message' => (string) ($p['message'] ?? ''),
            'terms' => (string) ($p['terms'] ?? ''), 'terms_required' => !empty($p['terms_required']),
            'max_downloads' => (int) ($p['max_downloads'] ?? 0), 'allow_zip' => !empty($p['allow_zip']),
            'expires' => (string) ($p['expires'] ?? ''), 'refs' => array_values(array_map('strval', (array) $refs))];
    }

    /** Vorgaben für neue Links (Einstellungen der Erweiterung: Nutzungshinweis, Laufzeit) */
    public static function defaults(): array
    {
        $s = app()->settings;
        return ['title' => '', 'recipient_name' => '', 'recipient_email' => '', 'message' => '',
            'terms' => (string) $s->get('members.links_terms', ''), 'terms_required' => (bool) $s->get('members.links_terms_required', false),
            'max_downloads' => 0, 'allow_zip' => 1, 'expires' => date('Y-m-d', time() + 86400 * max(1, (int) $s->get('members.links_days', Links::DEFAULT_DAYS)))];
    }

    /** Dateien für die Anzeige in der Verwaltung: ref, Name, Vorschau, Art, Größe, Downloads, Rechte-Hinweis */
    public static function files(array $refs, array $counts = [], int $max = 0): array
    {
        $out = [];
        foreach ($refs as $ref) {
            $m = Links::media($ref);
            $n = $counts[$ref] ?? 0;
            $until = $m ? trim((string) ($m['rights_until'] ?? '')) : '';
            $out[] = ['ref' => $ref, 'ok' => (bool) $m, 'name' => $m ? Media::displayName($m) : __('Datei nicht mehr vorhanden'),
                'file' => $m ? Links::filename($m) : '', 'kind' => $m ? Media::kind((string) $m['mime']) : '', 'size' => (int) ($m['size'] ?? 0),
                'thumb' => $m && Media::kind((string) $m['mime']) === 'image' ? Media::url($m, 160) : '',
                'pool' => $m['_pool'] ?? '', 'downloads' => $n, 'left' => $max > 0 ? max(0, $max - $n) : null,
                'rights' => $until !== '' && $until < date('Y-m-d') ? $until : ''];
        }
        return $out;
    }

    // ------------------------------------------------------------------ Seiten

    public function index(Request $r): Response
    {
        $this->guard($r);
        $filter = in_array($f = (string) ($r->query['zustand'] ?? ''), ['active', 'expired', 'revoked'], true) ? $f : '';
        $s = app()->settings;
        return $this->page('links', ['links' => Links::all($filter), 'filter' => $filter, 'all' => Links::all(), 'defaults' => ['days' => (int) $s->get('members.links_days', Links::DEFAULT_DAYS),
            'terms' => (string) $s->get('members.links_terms', ''), 'terms_required' => (bool) $s->get('members.links_terms_required', false)]], __('Download-Links'));
    }

    /** POST /admin/download-links/vorgaben – Laufzeit und Nutzungshinweis für neue Links */
    public function saveDefaults(Request $r): Response
    {
        $this->guard($r);
        $s = app()->settings;
        $s->set('members.links_days', max(1, min(Links::MAX_DAYS, (int) ($r->post['days'] ?? Links::DEFAULT_DAYS))));
        $s->set('members.links_terms', trim(mb_substr((string) ($r->post['terms'] ?? ''), 0, 4000)));
        $s->set('members.links_terms_required', !empty($r->post['terms_required']) ? 1 : 0);
        return $this->to(self::HOME, 'success', __('Vorgaben gespeichert.'));
    }

    public function create(Request $r): Response
    {
        $this->guard($r);
        $refs = array_values(array_filter(explode(',', (string) ($r->query['dateien'] ?? '')), [Links::class, 'validRef']));
        return $this->page('link', ['link' => null, 'v' => self::defaults(), 'files' => self::files($refs)], __('Neuer Download-Link'));
    }

    public function store(Request $r): Response
    {
        $this->guard($r);
        $in = self::input($r);
        [$id, $errors] = Links::save(null, $in);
        if ($errors) return $this->page('link', ['link' => null, 'v' => $in, 'files' => self::files($in['refs']), 'errors' => $errors], __('Neuer Download-Link'), 422);
        $msg = __('Download-Link angelegt.');
        if (!empty($r->post['send']) && ($l = Links::find($id)) && $l['recipient_email'] !== '') $msg .= ' ' . $this->mail($l)[1];
        return $this->to(self::HOME . '/' . $id, 'success', $msg);
    }

    public function edit(Request $r, string $id): Response
    {
        $this->guard($r);
        $l = $this->load($id);
        $counts = Links::countsByRef((int) $l['id']);
        $v = ['expires' => substr((string) $l['expires_at'], 0, 10)] + $l;
        return $this->page('link', ['link' => $l, 'v' => $v, 'files' => self::files(Links::refs((int) $l['id']), $counts, (int) $l['max_downloads']),
            'log' => Links::log((int) $l['id']), 'visitors' => Links::visitors((int) $l['id']), 'total' => array_sum($counts)], (string) $l['title']);
    }

    public function update(Request $r, string $id): Response
    {
        $this->guard($r);
        $l = $this->load($id);
        $in = self::input($r);
        [, $errors] = Links::save((int) $l['id'], $in);
        if ($errors) {
            $counts = Links::countsByRef((int) $l['id']);
            return $this->page('link', ['link' => $l, 'v' => $in, 'files' => self::files($in['refs'], $counts, (int) $in['max_downloads']), 'errors' => $errors,
                'log' => Links::log((int) $l['id']), 'visitors' => Links::visitors((int) $l['id']), 'total' => array_sum($counts)], (string) $l['title'], 422);
        }
        return $this->to(self::HOME . '/' . (int) $l['id'], 'success', __('Gespeichert.'));
    }

    /** @return array{0: bool, 1: string} gesendet?, Meldung */
    private function mail(array $l): array
    {
        $err = Mail::downloadLink($l);
        if ($err !== null) return [false, __('E-Mail nicht gesendet: {error}', ['error' => $err])];
        Links::markMailed((int) $l['id']);
        return [true, __('E-Mail an {email} gesendet.', ['email' => $l['recipient_email']])];
    }

    public function send(Request $r, string $id): Response
    {
        $this->guard($r);
        $l = $this->load($id);
        if (Links::state($l) !== 'active') return $this->to(self::HOME . '/' . (int) $l['id'], 'error', __('Der Link ist nicht aktiv.'));
        if ($l['recipient_email'] === '') return $this->to(self::HOME . '/' . (int) $l['id'], 'error', __('Bitte zuerst eine E-Mail-Adresse eintragen.'));
        [$ok, $msg] = $this->mail($l);
        return $this->to(self::HOME . '/' . (int) $l['id'], $ok ? 'success' : 'error', $msg);
    }

    public function revoke(Request $r, string $id): Response
    {
        $this->guard($r);
        $l = $this->load($id);
        Links::revoke((int) $l['id']);
        return $this->to(self::HOME . '/' . (int) $l['id'], 'success', __('Link widerrufen – er funktioniert ab sofort nicht mehr.'));
    }

    public function reactivate(Request $r, string $id): Response
    {
        $this->guard($r);
        $l = $this->load($id);
        $exp = null;
        if (strtotime((string) $l['expires_at']) < time()) $exp = date('Y-m-d 23:59:59', time() + 86400 * Links::DEFAULT_DAYS);
        Links::reactivate((int) $l['id'], $exp);
        return $this->to(self::HOME . '/' . (int) $l['id'], 'success', $exp ? __('Link wieder aktiv, gültig bis {date}.', ['date' => \Core\Format::admin()->date($exp)]) : __('Link wieder aktiv.'));
    }

    public function renew(Request $r, string $id): Response
    {
        $this->guard($r);
        $l = $this->load($id);
        Links::renew((int) $l['id']);
        return $this->to(self::HOME . '/' . (int) $l['id'], 'success', __('Neuer Link erzeugt – der bisherige funktioniert nicht mehr.'));
    }

    public function delete(Request $r, string $id): Response
    {
        $this->guard($r);
        $l = $this->load($id);
        Links::delete((int) $l['id']);
        return $this->to(self::HOME, 'success', __('„{title}“ gelöscht.', ['title' => $l['title']]));
    }

    // ------------------------------------------------------------------ Mediathek (JSON)

    /** GET /admin/api/download-links – aktive Links für „Zu Download-Link hinzufügen“ und Vorgaben für den Dialog */
    public function apiList(Request $r): Response
    {
        $this->guard($r);
        $d = self::defaults();
        return Response::json(['ok' => true, 'links' => Links::activeList(), 'defaults' => ['expires' => $d['expires'], 'max' => date('Y-m-d', time() + 86400 * Links::MAX_DAYS)]]);
    }

    /** POST /admin/api/download-links – Link aus der Mediathek anlegen (refs, title, recipient_*, expires, message, send) */
    public function apiCreate(Request $r): Response
    {
        $this->guard($r);
        $in = self::input($r);
        $d = self::defaults();
        $in['terms'] = $d['terms'];
        $in['terms_required'] = $d['terms_required'];
        $in['allow_zip'] = true;
        [$id, $errors] = Links::save(null, $in);
        if ($errors) return Response::fail(implode(' ', $errors), 422, ['errors' => $errors]);
        $l = Links::find($id);
        $mail = null;
        if (!empty($r->post['send']) && $l && $l['recipient_email'] !== '') $mail = $this->mail($l)[1];
        return Response::json(['ok' => true, 'link' => Links::view(Links::find($id) ?? $l), 'mail' => $mail]);
    }

    /** POST /admin/api/download-links/{id}/dateien – Dateien hinzufügen */
    public function apiAdd(Request $r, string $id): Response
    {
        $this->guard($r);
        $l = $this->load($id);
        if (Links::state($l) !== 'active') return Response::fail(__('Der Link ist nicht aktiv.'));
        $n = Links::addRefs((int) $l['id'], (array) ($r->post['refs'] ?? []));
        return Response::json(['ok' => true, 'added' => $n, 'link' => Links::view($l)]);
    }
}
