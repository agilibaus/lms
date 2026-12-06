-- Gli inviti agli incontri dal vivo partono da soli (06/12, Alessandro).
--
-- Prima li mandava lo staff con «Invia inviti», e il doppione si evitava
-- solo finche' l'email era in coda. Ora li manda Pistacchio: quando
-- l'incontro viene creato e, a ogni giro di `bin/avvisi`, a chi e' diventato
-- atteso dopo (entrato nel gruppo o nel corso, corso pubblicato). Questa
-- tabella ricorda a chi l'invito e' gia' partito: la riga si scrive prima
-- dell'invio e la chiave unica impedisce i doppioni, come per i promemoria.
--
-- Gli incontri gia' invitati con il pulsante (`invites_sent_at` non vuoto):
-- si segnano come invitati tutti quelli attesi adesso, perche' il primo giro
-- non rimandi a tutti un secondo invito. Chi e' entrato dopo l'ultimo
-- «Invia inviti» resta segnato anche lui e non lo riceve: non c'e' modo di
-- sapere a chi era partito.
--
-- Si puo' rieseguire.

CREATE TABLE IF NOT EXISTS live_session_invites (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    session_id      INT UNSIGNED NOT NULL,
    user_id         INT UNSIGNED NOT NULL,
    sent_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_session_user (session_id, user_id),
    FOREIGN KEY (session_id) REFERENCES live_sessions(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- La condizione e' quella di `LiveSessionModel::atteso()`.
INSERT IGNORE INTO live_session_invites (session_id, user_id, sent_at)
SELECT ls.id, u.id, ls.invites_sent_at
FROM live_sessions ls
INNER JOIN users u ON (NOT EXISTS (
          SELECT 1 FROM modules m_b
          INNER JOIN courses c_b ON c_b.id = m_b.course_id
          WHERE m_b.id = ls.module_id AND c_b.is_published = 0)
     AND ((ls.group_id IS NOT NULL AND EXISTS (
          SELECT 1 FROM group_members gm_a
          WHERE gm_a.group_id = ls.group_id AND gm_a.user_id = u.id))
     OR (ls.group_id IS NULL AND EXISTS (
          SELECT 1 FROM modules m_a
          INNER JOIN enrollments e_a ON e_a.course_id = m_a.course_id
          WHERE m_a.id = ls.module_id AND e_a.user_id = u.id
            AND e_a.enrolled_at <= ls.ends_at
            AND (e_a.completed_at IS NULL OR e_a.completed_at > ls.created_at)))))
WHERE ls.invites_sent_at IS NOT NULL;
