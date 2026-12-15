<?php

namespace RockCommerce;

use ProcessWire\Page;
use ProcessWire\RockCommerce;
use ProcessWire\Wire;

use function ProcessWire\rockcommerce;
use function ProcessWire\wire;

/**
 * Admin payload for the bundle editor (search, product details, JSON)
 */
class BundleEditor extends Wire
{
  /**
   * Component rows of the stored JSON
   * (a list; an {items: [...]} object is read as well)
   */
  public static function decode(mixed $raw): array
  {
    if (is_string($raw)) $raw = json_decode($raw, true);
    if (!is_array($raw)) return [];
    if (!array_is_list($raw)) $raw = $raw['items'] ?? [];
    return is_array($raw) ? array_values($raw) : [];
  }

  /**
   * Alpine state for the product being edited
   */
  public static function state(Page $page): array
  {
    $items = [];
    $seq = 0;
    foreach (self::decode($page->getUnformatted(RockCommerce::field_bundle)) as $row) {
      if (!is_array($row)) continue;
      $pid = (int)($row['product'] ?? 0);
      if ($pid < 1) continue;
      $product = wire()->pages->get($pid);
      $detail = self::detail($product);
      $seq++;
      $items[] = [
        'uid' => $seq,
        'product' => $pid,
        'amount' => max(1, (int)($row['amount'] ?? 1)),
        'options' => self::optionObject($row['options'] ?? []),
        'labels' => self::labelObject($row['labels'] ?? []),
        'detail' => $detail,
        'missing' => $detail === null,
        'query' => '',
        'results' => [],
      ];
    }

    $root = rtrim(wire()->config->urls->root, '/');
    return [
      'pageId' => (int)$page->id,
      'seq' => $seq,
      'items' => $items,
      'images' => rockcommerce()->bundleEditorImages($page),
      'searchUrl' => $root . '/rockcommerce/bundle/search',
      'productUrl' => $root . '/rockcommerce/bundle/product',
    ];
  }

  /**
   * Storeable JSON. Empty string when the product is not a bundle.
   * Key order matches the Alpine editor so a reload does not look unsaved.
   */
  public static function encode(array $rows): string
  {
    $clean = self::sanitize($rows);
    if (!count($clean)) return '';
    return json_encode(
      $clean,
      JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
    );
  }

  public static function sanitize(array $rows): array
  {
    $clean = [];
    foreach ($rows as $row) {
      if (!is_array($row)) continue;
      $pid = (int)($row['product'] ?? 0);
      if ($pid < 1) continue;
      $options = [];
      $rawOptions = $row['options'] ?? [];
      if (!is_array($rawOptions)) $rawOptions = [];
      $varIDs = array_map('intval', array_keys($rawOptions));
      sort($varIDs);
      foreach ($varIDs as $varID) {
        if ($varID < 1) continue;
        $bucket = $rawOptions[$varID] ?? $rawOptions[(string)$varID] ?? null;
        if (!is_array($bucket)) continue;
        $optIDs = array_map('intval', array_keys($bucket));
        sort($optIDs);
        foreach ($optIDs as $optID) {
          if ($optID < 1) continue;
          $data = $bucket[$optID] ?? $bucket[(string)$optID] ?? [];
          if (!is_array($data)) $data = [];
          $price = str_replace(',', '.', trim((string)($data['price'] ?? '')));
          $options[(string)$varID][(string)$optID] = [
            'price' => is_numeric($price) ? $price : '',
            'label' => wire()->sanitizer->text($data['label'] ?? ''),
            'image' => max(0, (int)($data['image'] ?? 0)),
          ];
        }
      }
      $clean[] = [
        'product' => $pid,
        'amount' => max(1, (int)($row['amount'] ?? 1)),
        'options' => $options ? $options : new \stdClass(),
      ];
      // shop heading per choice group, only for groups that are in the bundle
      $labels = [];
      $rawLabels = $row['labels'] ?? [];
      if (!is_array($rawLabels)) $rawLabels = [];
      foreach ($rawLabels as $varID => $text) {
        $varID = (int)$varID;
        $text = wire()->sanitizer->text((string)$text);
        if ($varID < 1 || $text === '' || !isset($options[(string)$varID])) continue;
        $labels[(string)$varID] = $text;
      }
      ksort($labels, SORT_NUMERIC);
      if ($labels) $clean[array_key_last($clean)]['labels'] = $labels;
    }
    return $clean;
  }

  /**
   * Variations and flags for one component product
   */
  public static function detail(Page $product): ?array
  {
    if (!$product->id || empty($product->isProduct)) return null;
    $variations = [];
    foreach ($product->variations() ?: [] as $variation) {
      if (!$variation instanceof ProductVariation) continue;
      $options = [];
      foreach ($variation->options() ?: [] as $opt) {
        $options[] = [
          'id' => (int)$opt->option->id,
          'title' => self::plain($opt->title),
          'price' => self::plain($opt->price),
        ];
      }
      $variations[] = [
        'id' => (int)$variation->id,
        'title' => self::plain($variation->title()),
        'required' => $variation->minoptions() > 0,
        'options' => $options,
      ];
    }
    return [
      'id' => (int)$product->id,
      'title' => self::plain($product->getUnformatted('title')),
      'sold' => (new Bundle($product))->isSold($product),
      'bundle' => $product->isBundle(),
      'variations' => $variations,
    ];
  }

  /**
   * @return array<int, array{id:int, title:string, sold:bool}>
   */
  public static function search(string $q, int $exclude): array
  {
    $q = trim($q);
    if (mb_strlen($q) < 2) return [];
    $names = rockcommerce()->productTemplates;
    $tpl = implode('|', $names ? $names->getArray() : []);
    if ($tpl === '') return [];

    $selector = "template=$tpl, title%=" . wire()->sanitizer->selectorValue($q)
      . ", limit=30, include=hidden, sort=title";
    if ($exclude > 0) $selector .= ", id!=$exclude";

    $hits = [];
    foreach (wire()->pages->find($selector) as $p) {
      if (empty($p->isProduct)) continue;
      if ($p->isBundle()) continue;
      $hits[] = [
        'id' => (int)$p->id,
        'title' => self::plain($p->getUnformatted('title')),
        'sold' => (new Bundle($p))->isSold($p),
      ];
      if (count($hits) >= 12) break;
    }
    return $hits;
  }

  /**
   * Text for Alpine text nodes. Page titles are entity-encoded for HTML output.
   */
  protected static function plain(mixed $value): string
  {
    return wire()->sanitizer->unentities(trim((string)$value));
  }

  /**
   * Label map as JSON object (never []) so the editor can add keys
   */
  protected static function labelObject(mixed $labels): array|\stdClass
  {
    if (!is_array($labels)) return new \stdClass();
    $out = [];
    foreach ($labels as $varID => $text) {
      if ((int)$varID < 1) continue;
      $out[(string)(int)$varID] = wire()->sanitizer->text((string)$text);
    }
    return $out ?: new \stdClass();
  }

  /**
   * JSON object (never []) so the editor can add keys
   */
  protected static function optionObject(mixed $options): array|\stdClass
  {
    if (!is_array($options) || !count($options)) return new \stdClass();
    $clean = self::sanitize([[
      'product' => 1,
      'amount' => 1,
      'options' => $options,
    ]]);
    $opts = $clean[0]['options'] ?? new \stdClass();
    if ($opts instanceof \stdClass) return $opts;
    return $opts ?: new \stdClass();
  }
}
