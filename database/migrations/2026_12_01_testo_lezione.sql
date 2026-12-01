-- Il testo della lezione in MEDIUMTEXT (01/12): TEXT tiene al massimo 64 KB,
-- e una lezione lunga scritta con l'editor puo' superarli. Come gia'
-- l'informativa (privacy_versions.content_html).
--
-- Si puo' rieseguire: MODIFY su una colonna gia' MEDIUMTEXT non cambia niente.

ALTER TABLE lessons MODIFY content_html MEDIUMTEXT NULL;
