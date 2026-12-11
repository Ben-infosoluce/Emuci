-- ============================================================================
-- Ajout de 2 services POST-IMMATRICULATION (production)
-- ----------------------------------------------------------------------------
--   MORE1 — Modification Ré-immatriculation
--   MORE2 — Modification Primo
--
-- Ces services suivent la logique des autres services post-immatriculation :
--   * pas d'article `billing_articles` (mapping X3 historique 1 article / service) ;
--   * montant TTC 5 900 F ;
--   * timbre 100 F géré comme les autres paiements.
--
-- Le code métier (MORE1 / MORE2) est porté par `detail_type_services.code` :
-- VentilationService l'utilise comme code article X3 quand aucun catalogue
-- n'existe (voir legacyArticleCode()).
--
-- Script idempotent : peut être relancé sans créer de doublon.
-- ============================================================================

SET @now := NOW();

-- ----------------------------------------------------------------------------
-- 1. Types de service (libellé du groupe affiché en caisse)
-- ----------------------------------------------------------------------------
INSERT INTO `type_services` (`nom_type_service`, `montant`, `id_service`)
SELECT 'Modification Ré-immatriculation', '5900', 3 FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `type_services`
    WHERE `id_service` = 3
      AND `nom_type_service` = 'Modification Ré-immatriculation'
);

INSERT INTO `type_services` (`nom_type_service`, `montant`, `id_service`)
SELECT 'Modification Primo', '5900', 3 FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `type_services`
    WHERE `id_service` = 3
      AND `nom_type_service` = 'Modification Primo'
);

SET @type_more1 := (
    SELECT `id` FROM `type_services`
    WHERE `id_service` = 3 AND `nom_type_service` = 'Modification Ré-immatriculation'
    ORDER BY `id` LIMIT 1
);
SET @type_more2 := (
    SELECT `id` FROM `type_services`
    WHERE `id_service` = 3 AND `nom_type_service` = 'Modification Primo'
    ORDER BY `id` LIMIT 1
);

-- ----------------------------------------------------------------------------
-- 2. Services sélectionnables (Post-immatriculation uniquement)
--    Aucun article `billing_articles` : mapping legacy MORE1 / MORE2.
-- ----------------------------------------------------------------------------
INSERT INTO `detail_type_services`
  (`id_type_services`, `id_service`, `id_site`, `id_entite`,
   `element_facturation`, `code`, `montant`, `statut`, `created_at`, `updated_at`)
SELECT @type_more1, 3, 2, 1,
       'Modification Ré-immatriculation', 'MORE1', '5900', 1, @now, @now
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `detail_type_services` WHERE `code` = 'MORE1');

INSERT INTO `detail_type_services`
  (`id_type_services`, `id_service`, `id_site`, `id_entite`,
   `element_facturation`, `code`, `montant`, `statut`, `created_at`, `updated_at`)
SELECT @type_more2, 3, 2, 1,
       'Modification Primo', 'MORE2', '5900', 1, @now, @now
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `detail_type_services` WHERE `code` = 'MORE2');

-- ----------------------------------------------------------------------------
-- 3. Contrôles
-- ----------------------------------------------------------------------------
-- SELECT d.id, d.element_facturation, d.code, d.montant, d.id_type_services,
--        t.nom_type_service, d.id_site, d.statut
--   FROM detail_type_services d
--   LEFT JOIN type_services t ON t.id = d.id_type_services
--  WHERE d.code IN ('MORE1', 'MORE2');
--
-- Attendu : 2 lignes, montant = 5900, statut = 1, aucun article billing_articles.
--
-- SELECT COUNT(*) FROM billing_articles b
--   JOIN detail_type_services d ON d.id = b.detail_type_service_id
--  WHERE d.code IN ('MORE1', 'MORE2');
-- Attendu : 0.
