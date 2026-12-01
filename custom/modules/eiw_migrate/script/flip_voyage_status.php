<?php

/**
 * @file
 * Flips the published status of every Voyage node (eiw_voyage): published
 * becomes unpublished and vice versa. Run it again to flip back.
 *
 * Usage: drush scr flip_voyage_status.php
 */

$storage = \Drupal::entityTypeManager()->getStorage('node');
$ids = array_values($storage->getQuery()
  ->accessCheck(FALSE)
  ->condition('type', 'eiw_voyage')
  ->sort('nid')
  ->execute());

$total = count($ids);
$done = 0;
foreach (array_chunk($ids, 50) as $chunk) {
  foreach ($storage->loadMultiple($chunk) as $node) {
    $node->setPublished(!$node->isPublished());
    $node->save();
  }
  $storage->resetCache($chunk);
  $done += count($chunk);
  echo "Flipped $done / $total\n";
}
