<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Auth\Auth;
use App\Core\CampoContato;
use App\Core\DataApertura;
use App\Core\GiroDelCerchio;
use App\Core\View;
use App\Models\GroupModel;
use App\Models\GroupNoticeModel;

/**
 * «Avvisa il gruppo» (28/12, Alessandro), dalla scheda del gruppo: lo scrive
 * chi pone la domanda del giro, l'Amministratore o il tutor del gruppo. Il
 * supervisore no.
 */
class GroupNoticeController extends AdminController
{
    /** @param array<string, string> $params */
    public function form(array $params): void
    {
        $this->pagina($this->gruppo($params), '', self::finoAlProposto(), null);
    }

    /** @param array<string, string> $params */
    public function store(array $params): void
    {
        $group = $this->gruppo($params);
        $testo = CampoContato::taglia((string) ($_POST['notice'] ?? ''), GroupNoticeModel::MAX_TESTO);
        $finoAl = (string) ($_POST['visible_until'] ?? '');
        $errore = self::errore($testo, $finoAl);

        if ($errore !== null) {
            // La stessa pagina con quello che era scritto, non un redirect che lo perde.
            http_response_code(422);
            $this->pagina($group, $testo, $finoAl, $errore);

            return;
        }

        $indirizzo = '/admin/groups/' . (int) $group['id'] . '/avviso';

        if (!GroupNoticeModel::crea((int) $group['id'], (int) Auth::id(), $testo, $finoAl)) {
            $this->fail('Il gruppo ha già un avviso in corso: toglilo prima di scriverne un altro.', $indirizzo);
        }

        $this->success('Avviso inviato.', $indirizzo);
    }

    /**
     * «Modifica» (31/12, Alessandro): il modulo con il testo e la data
     * dell'avviso in corso.
     *
     * @param array<string, string> $params
     */
    public function editForm(array $params): void
    {
        $group = $this->gruppo($params);
        $avviso = GroupNoticeModel::inCorso((int) $group['id']);

        if ($avviso === null) {
            $this->redirect('/admin/groups/' . (int) $group['id'] . '/avviso');
        }

        $this->pagina($group, (string) $avviso['notice'], (string) $avviso['visible_until'], null, true);
    }

    /** @param array<string, string> $params */
    public function update(array $params): void
    {
        $group = $this->gruppo($params);
        $testo = CampoContato::taglia((string) ($_POST['notice'] ?? ''), GroupNoticeModel::MAX_TESTO);
        $finoAl = (string) ($_POST['visible_until'] ?? '');
        $errore = self::errore($testo, $finoAl);

        if ($errore !== null) {
            http_response_code(422);
            $this->pagina($group, $testo, $finoAl, $errore, true);

            return;
        }

        $indirizzo = '/admin/groups/' . (int) $group['id'] . '/avviso';
        $nuovo = GroupNoticeModel::modifica((int) $group['id'], $testo, $finoAl);

        if ($nuovo === null) {
            $this->fail('L’avviso non è più in corso: scrivine uno nuovo.', $indirizzo);
        }

        $this->success($nuovo ? 'Avviso modificato: ora ricompare a tutti.' : 'Avviso salvato.', $indirizzo);
    }

    /** @param array<string, string> $params */
    public function destroy(array $params): void
    {
        $group = $this->gruppo($params);
        GroupNoticeModel::togli((int) $group['id']);

        $this->success('Avviso tolto.', '/admin/groups/' . (int) $group['id'] . '/avviso');
    }

    /**
     * «Ho letto», nell'avviso in cima a «I miei corsi».
     *
     * @param array<string, string> $params
     */
    public function letto(array $params): void
    {
        Auth::requireLogin();
        GroupNoticeModel::segnaLetto((int) $params['id'], (int) Auth::id());

        $this->redirect('/');
    }

    /** @param array<string, mixed> $group */
    private function pagina(array $group, string $testo, string $finoAl, ?string $errore, bool $modifica = false): void
    {
        $avviso = GroupNoticeModel::inCorso((int) $group['id']);

        View::render('admin/groups/avviso', [
            'pageTitle' => 'Avvisa il gruppo',
            'group' => $group,
            'avviso' => $avviso,
            'letture' => $avviso === null ? null : GroupNoticeModel::letture((int) $avviso['id']),
            'testo' => $testo,
            'finoAl' => $finoAl,
            'errore' => $errore,
            'modifica' => $modifica,
        ]);
    }

    /**
     * Il gruppo, se chi guarda puo' avvisarlo; altrimenti la pagina d'errore.
     *
     * @param array<string, string> $params
     * @return array<string, mixed>
     */
    private function gruppo(array $params): array
    {
        Auth::requirePermission('group.manage', 'group.manage_own');
        $group = GroupModel::find((int) $params['id']);

        if ($group === null) {
            $this->notFound('Gruppo non trovato.');
            exit;
        }

        if (!GiroDelCerchio::modera($group, (int) Auth::id(), Auth::role())) {
            $this->forbidden('Gli avvisi al gruppo li scrivono il suo tutor e l’Amministratore.');
            exit;
        }

        return $group;
    }

    private static function finoAlProposto(): string
    {
        return (new \DateTimeImmutable('+' . GroupNoticeModel::GIORNI . ' days'))->format('Y-m-d');
    }

    private static function errore(string $testo, string $finoAl): ?string
    {
        if ($testo === '') {
            return 'Scrivi il testo dell’avviso.';
        }

        $data = \DateTimeImmutable::createFromFormat('!Y-m-d', $finoAl);

        if ($data === false || $data->format('Y-m-d') !== $finoAl || $finoAl < date('Y-m-d')) {
            return 'Scegli fino a quando l’avviso è visibile: da oggi in poi.';
        }

        return DataApertura::troppoLontana($finoAl) ? 'La data è oltre due anni da oggi: controllala.' : null;
    }
}
