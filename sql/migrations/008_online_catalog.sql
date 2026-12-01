-- Additive migration: existing catalog records are never replaced.
CREATE TABLE IF NOT EXISTS `catalog_sources` (
  `provider` varchar(20) NOT NULL,
  `kind` varchar(10) NOT NULL,
  `external_id` varchar(64) NOT NULL,
  `movie_id` int DEFAULT NULL,
  `people_id` int DEFAULT NULL,
  `song_id` int DEFAULT NULL,
  `source_title` varchar(500) NOT NULL,
  `source_url` varchar(255) NOT NULL,
  `imported_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`provider`,`kind`,`external_id`),
  CONSTRAINT `fk_sources_movie` FOREIGN KEY (`movie_id`) REFERENCES `movies` (`movie_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_sources_person` FOREIGN KEY (`people_id`) REFERENCES `people` (`people_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_sources_song` FOREIGN KEY (`song_id`) REFERENCES `songs` (`song_id`) ON DELETE CASCADE,
  CONSTRAINT `ck_sources_owner` CHECK (
    (`kind`='movie' AND `movie_id` IS NOT NULL AND `people_id` IS NULL AND `song_id` IS NULL) OR
    (`kind`='person' AND `movie_id` IS NULL AND `people_id` IS NOT NULL AND `song_id` IS NULL) OR
    (`kind`='song' AND `movie_id` IS NULL AND `people_id` IS NULL AND `song_id` IS NOT NULL)
  )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO omdb_schema_migrations (version) VALUES ('008_online_catalog') ON DUPLICATE KEY UPDATE version=VALUES(version);
