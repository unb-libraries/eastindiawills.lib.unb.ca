<?php

/**
 * @file
 * Deletes will voyage paragraphs that no will references.
 *
 * Usage (in the container):
 *   drush php:script modules/custom/eiw_core/scripts/delete_orphaned_will_voyages.php
 *   drush php:script modules/custom/eiw_core/scripts/delete_orphaned_will_voyages.php apply
 *
 * Without "apply" it only reports. field_will_voyages is a plain entity
 * reference, so deleting a will (or re-importing the wills) used to leave
 * its "Voyages, Ships, and Roles" paragraphs behind; eiw_core_node_delete()
 * now cleans up after a will is deleted, and this clears the backlog.
 *
 * What counts as orphaned is eiw_core_orphaned_will_voyages(): a will
 * voyage paragraph that no paragraph reference field, on any entity type,
 * references in current data or in any revision. With "apply" each batch
 * is checked again just before it's deleted.
 */

$apply = ($extra[0] ?? '') === 'apply';
$storage = \Drupal::entityTypeManager()->getStorage('paragraph');
echo $apply ? "Applying.\n" : "Dry run (pass \"apply\" to delete).\n";

$all = array_map('intval', $storage->getQuery()
  ->accessCheck(FALSE)
  ->condition('type', 'eiw_will_voyage')
  ->execute());
$orphans = eiw_core_orphaned_will_voyages($all);
printf("%d will voyage paragraphs, %d referenced, %d orphaned.\n", count($all), count($all) - count($orphans), count($orphans));
if (!$orphans) {
  return;
}

// A sample, to see what's going.
echo "Sample:\n";
foreach ($storage->loadMultiple(array_slice($orphans, 0, 10)) as $paragraph) {
  $labels = [];
  foreach (['field_voyage', 'field_ship', 'field_role'] as $field) {
    $labels[] = $paragraph->get($field)->entity?->label() ?? '-';
  }
  printf("  %d (created %s): %s\n", $paragraph->id(), date('Y-m-d', (int) $paragraph->getCreatedTime()), implode(' | ', $labels));
}

if (!$apply) {
  return;
}
$deleted = 0;
foreach (array_chunk($orphans, 100) as $batch) {
  // Again, in case anything started referencing one since.
  $batch = eiw_core_orphaned_will_voyages($batch);
  if ($batch) {
    $storage->delete($storage->loadMultiple($batch));
    $deleted += count($batch);
  }
  $storage->resetCache();
}
printf("Deleted %d.\n", $deleted);
\Drupal::logger('eiw_core')->notice('Deleted @count orphaned will voyage paragraphs.', ['@count' => $deleted]);
