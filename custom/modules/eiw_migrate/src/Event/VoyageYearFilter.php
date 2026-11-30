<?php

namespace Drupal\eiw_migrate\Event;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\migrate\MigrateSkipRowException;
use Drupal\migrate\Plugin\MigrateIdMapInterface;
use Drupal\migrate\Row;
use Drupal\migrate_plus\Event\MigratePrepareRowEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Limits the voyage and ship migrations to the years in eiw_migrate.settings.
 *
 * Of those, only the voyages in INCLUDED_VOYAGES are imported.
 *
 * The CSVs cover the whole research period; only voyages departing in
 * voyage_years (inclusive), their stops, the ports those stops use, the ships
 * in service in those years, and those ships' own pictures are imported
 * (every ship type, with its picture, is imported regardless). Rows are
 * skipped as they are read, without touching the ID map, so "drush mim
 * --sync" also rolls back anything imported from them earlier.
 *
 * Rows matched to content that existed before the import (ID map marked
 * "preserve", e.g. a port term already on the site) are never skipped:
 * --sync deletes regardless of that mark, and the import must not delete
 * what it didn't create.
 */
class VoyageYearFilter implements EventSubscriberInterface {

  /**
   * The only voyages (voyage_id in eiw_voyages.csv) imported.
   *
   * The Company's outward sailings from England, as listed in the shipping
   * list of ref/eic-sailings.pdf (Appendix B, "Outward sailings"), matched
   * to the research CSV by year and ships. Voyages not in that list (voyages
   * within Asia, interlopers, other expeditions) are left out, and so are
   * their stops and any port only they used. Voyages must also depart within
   * voyage_years.
   */
  const INCLUDED_VOYAGES = [
    // 1601 First Separate Voyage (Lancaster)
    '1601-first-separate-voyage-lancaster',
    // 1604 Second Separate Voyage (Henry Middleton)
    '1604-second-separate-voyage-henry-middleton',
    // 1607 Third Separate Voyage (Keeling)
    '1607-third-separate-voyage-keeling',
    // 1608 Fourth Separate Voyage (Sharpeigh)
    '1608-fourth-separate-voyage-sharpeigh',
    // 1609 Fifth Separate Voyage (David Middleton)
    '1609-fifth-separate-voyage-david-middleton',
    // 1610 Sixth Separate Voyage (Henry Middleton)
    '1610-sixth-separate-voyage-henry-middleton',
    // 1611 Eighth Separate Voyage (Saris)
    '1611-eighth-separate-voyage-saris',
    // 1611 Seventh Separate Voyage (Hippon)
    '1611-seventh-separate-voyage-hippon',
    // 1612 Eleventh Separate Voyage (Solomon)
    '1612-eleventh-separate-voyage-solomon',
    // 1612 Ninth Separate Voyage (Marlowe)
    '1612-ninth-separate-voyage-marlowe',
    // 1612 Tenth Separate Voyage (Best)
    '1612-tenth-separate-voyage-best',
    // 1613 Twelfth Separate Voyage (Newport)
    '1613-twelfth-separate-voyage-newport',
    // 1614 Advice and Attendant to Bantam
    '1614-advice-and-attendant-to-bantam',
    // 1614 Concord to Bantam
    '1614-concord-to-bantam',
    // 1614 Fleet to Bantam (D. Middleton)
    '1614-fleet-to-bantam-d-middleton',
    // 1614 Fleet to Surat (Downton)
    '1614-fleet-to-surat-downton',
    // 1615 Fleet to Bantam (Castleton)
    '1615-fleet-to-bantam-castleton',
    // 1615 Fleet to Surat (Keeling)
    '1615-fleet-to-surat-keeling',
    // 1616 Fleet to Surat (Joseph)
    '1616-fleet-to-surat-joseph',
    // 1617 Fleet to Surat (Pring)
    '1617-fleet-to-surat-pring',
    // 1617 Hope to Bantam (Newport)
    '1617-hope-to-bantam-newport',
    // 1618 Bear and Star to Bantam (Barwick)
    '1618-bear-and-star-to-bantam-barwick',
    // 1618 Fleet to Bantam (Dale)
    '1618-fleet-to-bantam-dale',
    // 1618 Fleet to Surat (Bonner)
    '1618-fleet-to-surat-bonner',
    // 1619 Bull to Bantam (Adams)
    '1619-bull-to-bantam-adams',
    // 1619 Fleet to Bantam (Clevenger)
    '1619-fleet-to-bantam-clevenger',
    // 1619 Fleet to Surat (Bickley)
    '1619-fleet-to-surat-bickley',
    // 1620 Fleet to Bantam (Fitzherbert)
    '1620-fleet-to-bantam-fitzherbert',
    // 1620 Fleet to Surat (Shillinge)
    '1620-fleet-to-surat-shillinge',
    // 1621 Fleet to Surat (Weddell)
    '1621-fleet-to-surat-weddell',
    // 1621 Rose and Richard discovery voyage
    '1621-rose-and-richard-discovery-voyage',
    // 1622 Fleet to Surat (Hall)
    '1622-fleet-to-surat-hall',
    // 1623 Fleet to Batavia (Bickley)
    '1623-fleet-to-batavia-bickley',
    // 1623 William to Surat (Brown)
    '1623-william-to-surat-brown',
    // 1624 Fleet to Surat (Weddell)
    '1624-fleet-to-surat-weddell',
    // 1625 Fleet to Surat (Blyth)
    '1625-fleet-to-surat-blyth',
    // 1625 London to Batavia (Browne)
    '1625-london-to-batavia-browne',
    // 1626 Expedition voyage to Batavia (Jesson)
    '1626-expedition-voyage-to-batavia-jesson',
    // 1626 Fleet to Batavia and Surat (Swanley)
    '1626-fleet-to-batavia-and-surat-swanley',
    // 1626 Fleet to Surat (Brown)
    '1626-fleet-to-surat-brown',
    // 1627 Fleet to Surat (Hall)
    '1627-fleet-to-surat-hall',
    // 1628 Jonas and Expedition to Surat (Swanley)
    '1628-jonas-and-expedition-to-surat-swanley',
    // 1629 Fleet to Surat and Persia (Weddell)
    '1629-fleet-to-surat-and-persia-weddell',
    // 1630 Fleet to Surat (Rastell)
    '1630-fleet-to-surat-rastell',
    // 1630 Hopewell to Coromandel
    '1630-hopewell-to-coromandel',
  ];

  /**
   * Port IDs used by in-range stops, built once per request.
   */
  protected ?array $ports = NULL;

  /**
   * Image IDs used by ship types and in-range ships, built once per request.
   */
  protected ?array $images = NULL;

  public function __construct(
    protected ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    // MigrateEvents::PREPARE_ROW (migrate_plus), by value: see ItemMigrateEvent.
    return ['migrate_plus.prepare_row' => 'onPrepareRow'];
  }

  /**
   * Skips voyages, stops and ports outside the configured years.
   */
  public function onPrepareRow(MigratePrepareRowEvent $event): void {
    $row = $event->getRow();
    $map = $event->getMigration()->getIdMap()->getRowBySource($row->getSourceIdValues());
    if (($map['rollback_action'] ?? NULL) == MigrateIdMapInterface::ROLLBACK_PRESERVE) {
      return;
    }
    switch ($event->getMigration()->id()) {
      case 'eiw_4_voyages':
        $this->skipIfExcluded($row->getSourceProperty('voyage_id'));
        $this->skipUnlessInRange($row->getSourceProperty('year'));
        break;

      case 'eiw_3_voyage_stops':
        $this->skipIfExcluded($row->getSourceProperty('voyage_id'));
        $this->skipUnlessInRange($row->getSourceProperty('voyage_year'));
        break;

      case 'eiw_2_ports':
        if (!isset($this->usedPorts()[$row->getSourceProperty('port_id')])) {
          [$from, $to] = $this->range();
          // FALSE: leave the ID map alone, so --sync can roll back earlier imports.
          throw new MigrateSkipRowException("port not used by any voyage departing {$from}–{$to}", FALSE);
        }
        break;

      case 'eiw_6_ship_identities':
        if (!$this->shipInRange($row->getSource())) {
          [$from, $to] = $this->range();
          throw new MigrateSkipRowException("ship not in service {$from}–{$to}", FALSE);
        }
        break;

      case 'eiw_5_ship_images':
        if (!isset($this->usedImages()[$row->getSourceProperty('image_id')])) {
          [$from, $to] = $this->range();
          throw new MigrateSkipRowException("image not used by a ship type or any ship in service {$from}–{$to}", FALSE);
        }
        break;
    }
  }

  /**
   * Whether a ship (eiw_ship_identities.csv row) belongs in the range.
   *
   * In range if its service span overlaps the range, or any of its voyages
   * departs in it. A ship with no dates at all is kept: nothing says it
   * falls outside.
   */
  protected function shipInRange(array $ship): bool {
    [$from, $to] = $this->range();
    $years = array_filter(explode('|', $ship['voyage_years'] ?? ''), 'is_numeric');
    foreach ($years as $year) {
      if ($year >= $from && $year <= $to) {
        return TRUE;
      }
    }
    $start = is_numeric($ship['service_from'] ?? '') ? (int) $ship['service_from'] : NULL;
    $end = is_numeric($ship['service_to'] ?? '') ? (int) $ship['service_to'] : $start;
    $start ??= $end;
    if ($start === NULL) {
      return !$years;
    }
    return $start <= $to && $end >= $from;
  }

  /**
   * Throws a skip for a voyage (or a stop of one) not in INCLUDED_VOYAGES.
   */
  protected function skipIfExcluded(mixed $voyage_id): void {
    if (!in_array($voyage_id, self::INCLUDED_VOYAGES, TRUE)) {
      // FALSE: leave the ID map alone, so --sync can roll back earlier imports.
      throw new MigrateSkipRowException("voyage $voyage_id is not in the outward sailings list", FALSE);
    }
  }

  /**
   * Throws a skip for a year outside the range.
   */
  protected function skipUnlessInRange(mixed $year): void {
    [$from, $to] = $this->range();
    if (!is_numeric($year) || $year < $from || $year > $to) {
      throw new MigrateSkipRowException("voyage year $year outside {$from}–{$to}", FALSE);
    }
  }

  /**
   * The configured [from, to] years.
   */
  protected function range(): array {
    $years = $this->configFactory->get('eiw_migrate.settings')->get('voyage_years') ?? [];
    return [(int) ($years['from'] ?? 0), (int) ($years['to'] ?? PHP_INT_MAX)];
  }

  /**
   * Port IDs used by stops of in-range voyages, from the stops CSV.
   */
  protected function usedPorts(): array {
    if ($this->ports === NULL) {
      $this->ports = [];
      [$from, $to] = $this->range();
      foreach ($this->sourceRows('eiw_3_voyage_stops') as $stop) {
        if (is_numeric($stop['voyage_year']) && $stop['voyage_year'] >= $from && $stop['voyage_year'] <= $to
          && in_array($stop['voyage_id'], self::INCLUDED_VOYAGES, TRUE)) {
          $this->ports[$stop['port_id']] = TRUE;
        }
      }
    }
    return $this->ports;
  }

  /**
   * Image IDs used by ship types and in-range ships, from their CSVs.
   */
  protected function usedImages(): array {
    if ($this->images === NULL) {
      $this->images = [];
      foreach ($this->sourceRows('eiw_5_ship_types') as $type) {
        if ($type['image_id'] !== '') {
          $this->images[$type['image_id']] = TRUE;
        }
      }
      foreach ($this->sourceRows('eiw_6_ship_identities') as $ship) {
        if ($ship['image_id'] !== '' && $this->shipInRange($ship)) {
          $this->images[$ship['image_id']] = TRUE;
        }
      }
    }
    return $this->images;
  }

  /**
   * Reads the rows of a migration's CSV source, keyed by column name.
   */
  protected function sourceRows(string $migration): \Generator {
    $path = $this->configFactory->get("migrate_plus.migration.$migration")->get('source.path');
    if ($path && ($handle = fopen($path, 'r'))) {
      $header = fgetcsv($handle, escape: '');
      while (($values = fgetcsv($handle, escape: '')) !== FALSE) {
        yield array_combine($header, $values);
      }
      fclose($handle);
    }
  }

}
