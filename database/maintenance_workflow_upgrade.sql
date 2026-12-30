-- Pour une installation DI/BT antérieure à l’ajout du lien vers l’historique.
-- Exécuter uniquement si work_orders ne contient pas encore maintenance_id.
ALTER TABLE work_orders ADD COLUMN maintenance_id INT UNSIGNED NULL AFTER report;
