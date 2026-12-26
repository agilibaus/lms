<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth\Auth;
use App\Auth\GroupPeers;
use App\Core\CampoContato;
use App\Core\GiroDelCerchio;
use App\Core\PersonName;
use App\Core\View;
use App\Models\CourseModel;
use App\Models\GroupModel;
use App\Models\GroupQuestionModel;
use App\Models\LiveSessionModel;
use App\Core\Errore;

/**
 * La pagina di un gruppo vista da chi ne fa parte: il tutor al centro e i
 * compagni attorno, con la loro foto. Ci si arriva da «I miei gruppi» nel
 * profilo, non dalla barra laterale (deciso con Elena il 06/10: e' una
 * pagina che si apre ogni tanto, non un luogo dove si torna).
 *
 * Chi la puo' aprire lo decide `GroupPeers`, la stessa classe che decide chi
 * vede le foto.
 */
class GroupPageController
{
    /**
     * `?corso=N` se la pagina del gruppo e' aperta dal ramo del corso
     * (18/10): i moduli lo portano nel loro indirizzo e, dopo un'azione, si
     * torna alla pagina con il ramo. Lo fissa `gruppoVisibile()`.
     */
    private string $ramo = '';

    public function show(array $params): void
    {
        Auth::requireLogin();

        $group = GroupModel::find((int) $params['id']);

        if ($group === null) {
            Errore::pagina(404, 'Gruppo non trovato.');
            return;
        }

        if (!GroupPeers::canViewGroup((int) Auth::id(), (int) $group['id'])) {
            Errore::pagina(403, 'Non fai parte di questo gruppo.');
            return;
        }

        // Come compaiono gli studenti (07/10): ciascuno come ha scelto nel
        // profilo — nome e cognome, solo il nome, solo le iniziali — tranne
        // per l'admin e il tutor del gruppo, che vedono sempre tutto. Il nome
        // mostrato prende il posto di `full_name`, cosi' la vista e la scheda
        // della presentazione usano lo stesso. Il tutor al centro compare
        // sempre per intero. Lo studente si vede come lo vedono gli altri,
        // con «(tu)»: `nome()` qui sotto.
        $chiGuarda = (int) Auth::id();
        $vedeTutto = self::vedeTutto($group, $chiGuarda);
        $people = array_map(
            static fn (array $p): array => [
                'full_name' => self::nome($p, $chiGuarda, $vedeTutto),
                'tu' => (int) $p['id'] === $chiGuarda,
            ] + $p,
            GroupModel::peopleForPage((int) $group['id'])
        );

        // In ordine di nome mostrato, non di nome vero: chi ha scelto le
        // iniziali non deve finire in mezzo a chi ha il suo stesso cognome.
        usort($people, static fn (array $a, array $b): int
            => strcmp(mb_strtolower((string) $a['full_name']), mb_strtolower((string) $b['full_name'])) ?: ((int) $a['id'] <=> (int) $b['id']));

        $groupId = (int) $group['id'];
        $memberIds = array_map('intval', GroupModel::memberIds($groupId));
        $modera = GiroDelCerchio::modera($group, $chiGuarda, Auth::role());
        $partecipa = GiroDelCerchio::partecipa($memberIds, $chiGuarda);

        // Il giro del cerchio (12/10): la domanda aperta e le risposte.
        $domanda = GroupQuestionModel::current($groupId);
        $risposte = [];
        $contate = 0;

        if ($domanda !== null) {
            $tutte = GroupQuestionModel::answers((int) $domanda['id']);
            $contate = GiroDelCerchio::contate($tutte);
            $risposte = self::conNomi(GiroDelCerchio::visibili($tutte, $chiGuarda, $modera), $chiGuarda, $vedeTutto);

            // Le foto che chi guarda non puo' vedere non si mostrano (18/12):
            // il server le rifiuterebbe, e al loro posto ci sarebbe
            // un'immagine rotta. Al loro posto la sagoma, come per chi la
            // foto non ce l'ha. Succede con chi ha posto la domanda e del
            // gruppo non fa piu' parte, o con chi ha risposto ed e' uscito.
            $visibili = GroupPeers::fotoVisibili($chiGuarda, array_merge(
                [(int) $domanda['author_id']],
                array_map(static fn (array $r): int => (int) $r['user_id'], $risposte)
            ));

            if (!in_array((int) $domanda['author_id'], $visibili, true)) {
                $domanda['author_avatar'] = null;
            }

            $risposte = array_map(static fn (array $r): array => in_array((int) $r['user_id'], $visibili, true)
                ? $r : ['avatar_path' => null] + $r, $risposte);
        }

        // Il prossimo incontro del gruppo, con chi ha detto «Ci sarò». Chi
        // modera (il tutor del gruppo, l'admin) vede anche quello di un corso
        // in bozza, che prepara; i partecipanti no (06/11).
        $incontro = LiveSessionModel::prossimoDelGruppo($groupId, $modera);
        $ciSaranno = [];

        if ($incontro !== null) {
            $ciSaranno = array_map(
                static fn (array $p): array => [
                    'full_name' => self::nome($p, $chiGuarda, $vedeTutto),
                    'tu' => (int) $p['id'] === $chiGuarda,
                ] + $p,
                LiveSessionModel::ciSaranno((int) $incontro['id'])
            );
        }

        // Un testo rifiutato (troppo lungo, vuoto) torna nel campo.
        $daRiprendere = $_SESSION['gruppo_da_riprendere'] ?? null;
        unset($_SESSION['gruppo_da_riprendere']);

        View::render('profile/group', [
            'pageTitle' => self::titoloPerChiGuarda($group),
            'group' => $group,
            'tutor' => GroupModel::tutorForPage($groupId),
            'people' => $people,
            'partecipanti' => count($memberIds),
            'modera' => $modera,
            'partecipa' => $partecipa,
            'domanda' => $domanda,
            'risposte' => $risposte,
            'contate' => $contate,
            'archivio' => GroupQuestionModel::countArchive($groupId),
            'incontro' => $incontro,
            'ciSaranno' => $ciSaranno,
            'ciSaro' => in_array($chiGuarda, array_map(static fn (array $p): int => (int) $p['id'], $ciSaranno), true),
            'chiGuarda' => $chiGuarda,
            'daRiprendere' => is_array($daRiprendere) && (int) ($daRiprendere['gruppo'] ?? 0) === $groupId ? $daRiprendere : null,
            'corso' => self::corsoDelRamo($groupId),
        ]);
    }

    /** Le domande passate, con le loro risposte: si leggono e basta. */
    public function archive(array $params): void
    {
        [$group, $chiGuarda, $modera] = $this->gruppoVisibile((int) $params['id']);
        $vedeTutto = self::vedeTutto($group, $chiGuarda);

        $domande = array_map(
            static fn (array $q): array => $q + ['risposte' => self::conNomi(
                GiroDelCerchio::visibili(GroupQuestionModel::answers((int) $q['id']), $chiGuarda, $modera),
                $chiGuarda,
                $vedeTutto
            )],
            GroupQuestionModel::archive((int) $group['id'])
        );

        View::render('profile/group_archive', [
            'pageTitle' => 'Domande passate · ' . self::titoloPerChiGuarda($group),
            'group' => $group,
            'domande' => $domande,
            'modera' => $modera,
            'chiGuarda' => $chiGuarda,
            'corso' => self::corsoDelRamo((int) $group['id']),
        ]);
    }

    /**
     * Il corso da cui si arriva dal ramo della sidebar («Il mio gruppo»,
     * 18/10), se e' uno dei corsi del gruppo: allora la pagina del gruppo
     * tiene il ramo di quel corso (`CorsoCorrente`). Senza, o con un corso
     * che non e' del gruppo, il ramo non c'e'.
     *
     * @return array<string, mixed>|null
     */
    private static function corsoDelRamo(int $groupId): ?array
    {
        $chiesto = (int) ($_GET['corso'] ?? 0);

        return $chiesto > 0 && in_array($chiesto, GroupModel::courseIds($groupId), true) ? CourseModel::find($chiesto) : null;
    }

    /** Una domanda nuova al gruppo: la precedente passa all'archivio. */
    public function ask(array $params): void
    {
        [$group, $chiGuarda, $modera] = $this->gruppoVisibile((int) $params['id']);
        $qui = '/gruppi/' . (int) $group['id'];

        if (!$modera) {
            $this->vietato('Solo il tutor del gruppo e l\'Amministratore pongono le domande al gruppo.');
        }

        $testo = CampoContato::taglia((string) ($_POST['question'] ?? ''), GroupQuestionModel::MAX_DOMANDA);

        if ($testo === '') {
            $this->torna($qui . '#giro', 'Scrivi la domanda da porre al gruppo.', false);
        }

        GroupQuestionModel::create((int) $group['id'], $chiGuarda, $testo);
        $this->torna($qui . '#giro', 'Domanda posta al gruppo. La precedente, con le sue risposte, è fra le domande passate.', true);
    }

    /** La propria risposta alla domanda aperta: scriverla, cambiarla, toglierla. */
    public function answer(array $params): void
    {
        [$group, $chiGuarda] = $this->gruppoVisibile((int) $params['id']);
        $groupId = (int) $group['id'];
        $qui = '/gruppi/' . $groupId . '#giro';

        if (!GiroDelCerchio::partecipa(array_map('intval', GroupModel::memberIds($groupId)), $chiGuarda)) {
            $this->vietato('Rispondono i partecipanti del gruppo.');
        }

        $domanda = GroupQuestionModel::current($groupId);

        // Si risponde solo alla domanda aperta: se nel frattempo ne e' arrivata
        // un'altra, la risposta non finisce su quella sbagliata.
        if ($domanda === null || (int) $domanda['id'] !== (int) ($_POST['question_id'] ?? 0)) {
            $this->torna($qui, 'Nel frattempo è arrivata una domanda nuova: rispondi a questa.', false);
        }

        $esistente = GroupQuestionModel::answerOf((int) $domanda['id'], $chiGuarda);

        if ($esistente !== null && $esistente['hidden_at'] !== null) {
            $this->torna($qui, 'La tua risposta è stata nascosta: non si può più cambiare.', false);
        }

        $grezzo = str_replace("\r\n", "\n", trim((string) ($_POST['answer'] ?? '')));

        if (mb_strlen($grezzo) > GroupQuestionModel::MAX_RISPOSTA) {
            $_SESSION['gruppo_da_riprendere'] = ['gruppo' => $groupId, 'answer' => $grezzo];
            $this->torna($qui, 'La risposta supera di ' . (mb_strlen($grezzo) - GroupQuestionModel::MAX_RISPOSTA)
                . ' caratteri il limite di ' . GroupQuestionModel::MAX_RISPOSTA . '.', false);
        }

        if ($grezzo === '') {
            GroupQuestionModel::deleteAnswer((int) $domanda['id'], $chiGuarda);
            $this->torna($qui, $esistente !== null ? 'Risposta tolta.' : 'Scrivi la tua risposta.', $esistente !== null);
        }

        GroupQuestionModel::saveAnswer((int) $domanda['id'], $chiGuarda, $grezzo);
        $this->torna($qui, $esistente !== null ? 'Risposta cambiata.' : 'Risposta condivisa con il gruppo.', true);
    }

    /** Nasconde una risposta, o la rimette (`$params['come']`). */
    public function moderate(array $params): void
    {
        Auth::requireLogin();

        $risposta = GroupQuestionModel::findAnswer((int) $params['answerId']);

        if ($risposta === null) {
            Errore::pagina(404, 'Risposta non trovata.');
            exit;
        }

        [$group, $chiGuarda, $modera] = $this->gruppoVisibile((int) $risposta['group_id']);

        if (!$modera) {
            $this->vietato('Solo il tutor del gruppo e l\'Amministratore nascondono le risposte.');
        }

        $nascondi = ($_POST['azione'] ?? '') === 'nascondi';
        GroupQuestionModel::setHidden((int) $risposta['id'], $nascondi ? $chiGuarda : null);

        $aperta = GroupQuestionModel::current((int) $group['id']);
        $dove = $aperta !== null && (int) $aperta['id'] === (int) $risposta['question_id']
            ? '/gruppi/' . (int) $group['id'] . '#risposta-' . (int) $risposta['id']
            : '/gruppi/' . (int) $group['id'] . '/domande-passate#risposta-' . (int) $risposta['id'];

        $this->torna($dove, $nascondi
            ? 'Risposta nascosta: ora la vede solo chi l\'ha scritta.'
            : 'Risposta di nuovo visibile al gruppo.', true);
    }

    /** «Ci sarò» per il prossimo incontro del gruppo, e il suo contrario. */
    public function rsvp(array $params): void
    {
        [$group, $chiGuarda] = $this->gruppoVisibile((int) $params['id']);
        $groupId = (int) $group['id'];
        $qui = '/gruppi/' . $groupId;

        if (!GiroDelCerchio::partecipa(array_map('intval', GroupModel::memberIds($groupId)), $chiGuarda)) {
            $this->vietato('Dicono «Ci sarò» i partecipanti del gruppo.');
        }

        $incontro = LiveSessionModel::prossimoDelGruppo($groupId);

        if ($incontro === null || (int) $incontro['id'] !== (int) ($_POST['session_id'] ?? 0)) {
            $this->torna($qui, 'Questo incontro non è più il prossimo del gruppo.', false);
        }

        $ci = ($_POST['ci'] ?? '') === '1';
        LiveSessionModel::segnaCiSaro((int) $incontro['id'], $chiGuarda, $ci);
        $this->torna($qui, $ci ? 'Segnato: ci sarai.' : 'Tolto: non ci sarai.', true);
    }

    // ---------------------------------------------------------------

    /**
     * Chi vede i compagni sempre con nome e cognome, qualunque cosa abbiano
     * scelto: l'admin e il tutor **di questo gruppo** (decisione del 07/10).
     * Fino al 17/10 bastava il ruolo di tutor: un tutor che nel gruppo di un
     * collega era solo membro vedeva per intero anche chi aveva scelto le
     * iniziali. Ora chi e' nel gruppo come membro, tutor o no, vede i
     * compagni come ciascuno ha scelto. Una regola sola, per la pagina e per
     * le domande passate.
     *
     * @param array<string, mixed> $group
     */
    private static function vedeTutto(array $group, int $chiGuarda): bool
    {
        // Le stesse persone che moderano: il tutor solo se ha il ruolo di tutor (18/12).
        return GiroDelCerchio::modera($group, $chiGuarda, Auth::role());
    }

    /**
     * Il gruppo, se chi e' collegato lo puo' vedere; altrimenti 404 o 403.
     *
     * @return array{0: array<string, mixed>, 1: int, 2: bool}
     */
    private function gruppoVisibile(int $groupId): array
    {
        Auth::requireLogin();

        $group = GroupModel::find($groupId);

        if ($group === null) {
            Errore::pagina(404, 'Gruppo non trovato.');
            exit;
        }

        $chiGuarda = (int) Auth::id();

        if (!GroupPeers::canViewGroup($chiGuarda, $groupId)) {
            $this->vietato('Non fai parte di questo gruppo.');
        }

        $corso = self::corsoDelRamo($groupId);
        $this->ramo = $corso !== null ? '?corso=' . (int) $corso['id'] : '';

        return [$group, $chiGuarda, GiroDelCerchio::modera($group, $chiGuarda, Auth::role())];
    }

    /**
     * Le risposte con il nome come lo vede chi guarda (le stesse regole del
     * cerchio) e il segno «tu».
     *
     * @param list<array<string, mixed>> $risposte
     * @return list<array<string, mixed>>
     */
    private static function conNomi(array $risposte, int $chiGuarda, bool $vedeTutto): array
    {
        return array_map(static function (array $r) use ($chiGuarda, $vedeTutto): array {
            $persona = ['id' => (int) $r['persona_id'], 'full_name' => $r['full_name'], 'first_name' => $r['first_name'],
                'last_name' => $r['last_name'], 'name_display' => $r['name_display']];

            return ['nome' => self::nome($persona, $chiGuarda, $vedeTutto), 'mia' => (int) $r['user_id'] === $chiGuarda] + $r;
        }, $risposte);
    }

    /**
     * Il nome di una persona nella pagina del gruppo, come lo vede chi guarda
     * (17/12, Alessandro). Lo studente vede se stesso come lo vedono gli
     * altri: nel gruppo la sua scelta del profilo si vede applicata, e la
     * vista aggiunge «(tu)». Prima si vedeva per intero, accanto alle
     * iniziali del nome intero, e la scelta sembrava non aver fatto niente.
     * Fuori dal gruppo (menu, profilo, Bacheca) ci si vede per intero.
     * Lo staff vede tutti per intero, se stesso compreso.
     *
     * @param array<string, mixed> $persona
     */
    private static function nome(array $persona, int $chiGuarda, bool $vedeTutto): string
    {
        $se = (int) $persona['id'] === $chiGuarda && !$vedeTutto;

        return PersonName::shown($persona, $se ? 0 : $chiGuarda, $vedeTutto);
    }

    private function torna(string $dove, string $messaggio, bool $bene): never
    {
        $_SESSION[$bene ? 'flash_success' : 'flash_error'] = $messaggio;

        // Il ramo del corso va prima dell'ancora: /gruppi/1?corso=2#giro.
        if ($this->ramo !== '') {
            $ancora = strpos($dove, '#');
            $dove = $ancora === false ? $dove . $this->ramo : substr($dove, 0, $ancora) . $this->ramo . substr($dove, $ancora);
        }

        header('Location: ' . $dove);
        exit;
    }

    private function vietato(string $messaggio): never
    {
        Errore::pagina(403, $messaggio);
        exit;
    }

    /**
     * «Gruppo Verde», non «Verde» (chiesto da Elena il 06/10): i nomi dei
     * gruppi sono spesso un colore o una parola sola, che da soli in cima
     * alla pagina non dicono di che cosa si tratta. Se il nome comincia gia'
     * con «Gruppo» la parola non si ripete.
     */
    public static function titolo(string $nome): string
    {
        return preg_match('/^gruppo\b/iu', $nome) === 1 ? $nome : 'Gruppo ' . $nome;
    }

    /**
     * Il titolo per chi guarda: allo staff con il codice identificativo, allo
     * studente senza (26/12).
     *
     * @param array<string, mixed> $group una riga di `GroupModel::find`
     */
    public static function titoloPerChiGuarda(array $group): string
    {
        return self::titolo((string) $group[Auth::hasRole('studente') ? 'name' : 'nome_staff']);
    }
}
