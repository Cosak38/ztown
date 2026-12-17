-- Copyright (C) 2026 Dippo (https://dippo.fr) - Licence GNU GPL v3
-- Vérification et optimisation de la table dictionnaire native Dolibarr llx_c_ziptown

CREATE TABLE IF NOT EXISTS llx_c_ziptown (
  rowid      integer AUTO_INCREMENT PRIMARY KEY,
  code       varchar(16)  NOT NULL,
  fk_county  integer,
  fk_pays    integer      NOT NULL DEFAULT 1,
  zip        varchar(10)  NOT NULL,
  town       varchar(180) NOT NULL,
  town_up    varchar(180),
  active     tinyint      NOT NULL DEFAULT 1
) ENGINE=innodb;

ALTER TABLE llx_c_ziptown ADD INDEX idx_c_ziptown_zip (zip);
ALTER TABLE llx_c_ziptown ADD INDEX idx_c_ziptown_town (town);
ALTER TABLE llx_c_ziptown ADD INDEX idx_c_ziptown_fk_pays (fk_pays);
