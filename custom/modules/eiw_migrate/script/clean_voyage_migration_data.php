<?php

/**
 * @file
 * Clears leftovers of earlier voyage imports before re-running them.
 *
 * Usage (in the container, eiw_migrate enabled):
 *   drush php:script modules/custom/eiw_migrate/script/clean_voyage_migration_data.php
 *   drush php:script modules/custom/eiw_migrate/script/clean_voyage_migration_data.php apply
 *
 * Without "apply" it only reports. Production's database holds the ID maps
 * of voyage imports whose records were later deleted, plus those records'
 * field rows. "drush mim --update" then tries to recreate records under
 * their old IDs (failing on the leftover field rows) or, where an old ID now
 * belongs to something else (a will, a page, a role term), would write
 * voyage data into it.
 *
 * With "apply" it:
 * - Empties the ID maps (and messages) of the ports, voyage stops, voyages,
 *   ship types and ship identities migrations. These find existing records
 *   by name or title (ports, voyages, ship types) or rebuild them with their
 *   voyage or ship (stops, identities), so nothing is duplicated. The ship
 *   images and ships maps are kept (clearing the images map would duplicate
 *   the image files).
 * - Deletes node, taxonomy term and paragraph field rows whose entity no
 *   longer exists.
 */

$apply = ($extra[0] ?? '') === 'apply';
$db = \Drupal::database();
$etm = \Drupal::entityTypeManager();
echo $apply ? "Applying.\n" : "Dry run (pass \"apply\" to make changes).\n";

// ID maps: report every map's stale rows (destination gone or reused by a
// different kind of record); clear the ones listed above.
$maps = [
  'eiw_2_ports' => ['taxonomy_term', TRUE],
  'eiw_3_voyage_stops' => ['paragraph', TRUE],
  'eiw_4_voyages' => ['node', TRUE],
  'eiw_5_ship_types' => ['taxonomy_term', TRUE],
  'eiw_6_ship_identities' => ['paragraph', TRUE],
  'eiw_5_ship_images' => ['file', FALSE],
  'eiw_7_ships' => ['node', FALSE],
];
foreach ($maps as $migration => [$entity_type, $clear]) {
  $table = "migrate_map_$migration";
  if (!$db->schema()->tableExists($table)) {
    echo "map $migration: no table\n";
    continue;
  }
  $definition = $etm->getDefinition($entity_type);
  $base = $definition->getBaseTable();
  $key = $definition->getKey('id');
  $total = $db->query("SELECT COUNT(*) FROM {" . $table . "}")->fetchField();
  $missing = $db->query("SELECT COUNT(*) FROM {" . $table . "} m LEFT JOIN {" . $base . "} b ON b.$key = m.destid1 WHERE m.destid1 IS NOT NULL AND b.$key IS NULL")->fetchField();
  echo "map $migration: $total rows, $missing pointing at missing records";
  if ($clear && $total) {
    if ($apply) {
      $db->truncate($table)->execute();
      if ($db->schema()->tableExists("migrate_message_$migration")) {
        $db->truncate("migrate_message_$migration")->execute();
      }
      echo " - cleared";
    }
    else {
      echo " - would clear";
    }
  }
  echo "\n";
}

// Field rows of entities that no longer exist.
$orphans = 0;
foreach (['node', 'taxonomy_term', 'paragraph'] as $entity_type) {
  $mapping = $etm->getStorage($entity_type)->getTableMapping();
  $definition = $etm->getDefinition($entity_type);
  $base = $definition->getBaseTable();
  $key = $definition->getKey('id');
  foreach (\Drupal::service('entity_field.manager')->getFieldStorageDefinitions($entity_type) as $storage_definition) {
    if (!$mapping->requiresDedicatedTableStorage($storage_definition)) {
      continue;
    }
    foreach ([$mapping->getDedicatedDataTableName($storage_definition), $mapping->getDedicatedRevisionTableName($storage_definition)] as $table) {
      if (!$db->schema()->tableExists($table)) {
        continue;
      }
      $where = "FROM {" . $table . "} f LEFT JOIN {" . $base . "} b ON b.$key = f.entity_id WHERE b.$key IS NULL";
      $count = $db->query("SELECT COUNT(*) $where")->fetchField();
      if (!$count) {
        continue;
      }
      $orphans += $count;
      if ($apply) {
        $db->query("DELETE f $where");
      }
      echo ($apply ? 'deleted' : 'would delete') . " $count orphaned rows from $table\n";
    }
  }
}
echo $orphans ? '' : "no orphaned field rows\n";
