<?php

namespace RockCommerce;

use ProcessWire\NullPage;
use ProcessWire\Page;
use ProcessWire\RockCommerce;
use ProcessWire\Wire;
use RockMoney\Money;

use function ProcessWire\rockcommerce;
use function ProcessWire\rockmoney;

/**
 * Bundle logic of a product that has components in rockcommerce_bundle
 *
 * A bundle is sold as ONE cart item. Its variation string uses the same
 * format as regular variations ("pvID:optID-pvID:optID") but the keys are
 * the ProductVariation ids of the bundle's components. The canonical
 * string always contains every offered group (fixed and chosen ones).
 *
 * Price = net price of the bundle product + surcharges of all options
 * defined in the bundle config.
 */
class Bundle extends Wire
{
  private ?array $groups = null;
  private ?array $items = null;
  private ?bool $available = null;

  public function __construct(public Page $product)
  {
    parent::__construct();
  }

  /**
   * Is the bundle buyable right now?
   */
  public function isAvailable(): bool
  {
    if ($this->available !== null) return $this->available;
    return $this->available = !count($this->problems());
  }

  /**
   * Component items in editor order
   * @return BundleItem[]
   */
  public function items(): array
  {
    if ($this->items !== null) return $this->items;
    $rows = BundleEditor::decode($this->product->getUnformatted(RockCommerce::field_bundle));
    $items = [];
    foreach ($rows as $i => $row) {
      if (!is_array($row)) continue;
      $pid = (int)($row['product'] ?? 0);
      if ($pid < 1) continue;
      $page = $this->wire->pages->get($pid);
      $product = ($page instanceof Page && $page->id && !empty($page->isProduct)) ? $page : new NullPage();
      $config = $row['options'] ?? [];
      if (!is_array($config)) $config = [];
      $labels = $row['labels'] ?? [];
      if (!is_array($labels)) $labels = [];
      $items[] = new BundleItem(
        id: $i,
        component: $product instanceof NullPage ? null : $product,
        amount: max(1, (int)($row['amount'] ?? 1)),
        optionConfig: $config,
        labels: $labels,
      );
    }
    return $this->items = $items;
  }

  /**
   * Option groups of all components that are offered in this bundle
   * (groups without allowed options are not part of the bundle)
   *
   * Every group: see BundleItem::groups() plus 'key' => 'pvID'
   */
  public function groups(): array
  {
    if ($this->groups !== null) return $this->groups;
    $groups = [];
    foreach ($this->items() as $item) {
      foreach ($item->groups() as $group) {
        if (!$group['configured']) continue;
        $groups[] = $group;
      }
    }
    return $this->groups = $groups;
  }

  /**
   * Groups where the customer has a choice (more than one option)
   */
  public function choiceGroups(): array
  {
    return array_values(array_filter(
      $this->groups(),
      fn($g) => count($g['options']) > 1,
    ));
  }

  /**
   * Shop heading of a choice group (custom label or variation title)
   */
  public function groupLabel(array $group): string
  {
    return $this->plain($group['label'] ?: $group['variation']->title());
  }

  /**
   * Canonical variation string for the given choices
   * $picks: [variationID => optionID] of the choice groups,
   * fixed groups are added automatically. Returns false if invalid.
   */
  public function variationFromPicks(array $picks): string|false
  {
    $parts = [];
    foreach ($picks as $varID => $optID) $parts[] = (int)$varID . ':' . (int)$optID;
    return $this->normalizeVariation(implode('-', $parts));
  }

  /**
   * All buyable combinations of the choice groups (cross product)
   *
   * Every combination:
   * [
   *   'variation' => '6807:6810-6819:6822', // canonical string for the cart
   *   'choices' => BundleOption[], // only the options the customer chose
   *   'options' => BundleOption[], // all options (fixed + chosen)
   *   'label' => 'Akku 915 Wh', // labels of the chosen options
   *   'image' => 2, // first image override of the chosen options (1-based) or 0
   *   'net' => Money, // bundle price
   *   'regularNet' => Money, // sum of the components' regular prices
   *   'savingsNet' => Money, // regularNet - net (zero if negative)
   * ]
   */
  public function combinations(): array
  {
    if (!$this->isAvailable()) return [];

    // build cross product of all groups (fixed groups have one option)
    $combos = [[]];
    foreach ($this->groups() as $group) {
      $next = [];
      foreach ($combos as $combo) {
        foreach ($group['options'] as $option) {
          $next[] = array_merge($combo, [$option]);
        }
      }
      $combos = $next;
    }

    $result = [];
    foreach ($combos as $options) $result[] = $this->combination($options);
    return $result;
  }

  /**
   * Get data of a single combination from a variation string
   * Returns false if the string does not describe a valid combination.
   */
  public function combinationFromString(string $variation): array|false
  {
    $options = $this->optionsFromString($variation);
    if ($options === false) return false;
    return $this->combination($options);
  }

  /**
   * @param BundleOption[] $options
   */
  protected function combination(array $options): array
  {
    $choices = array_values(array_filter(
      $options,
      fn(BundleOption $o) => count($this->group($o->variation->id)['options'] ?? []) > 1,
    ));
    $image = 0;
    foreach ($choices as $o) {
      if (!$o->image) continue;
      $image = $o->image;
      break;
    }
    $net = $this->priceFromOptions($options);
    $regular = $this->regularFromOptions($options);
    $savings = $regular->isGreaterThan($net)
      ? $regular->minus($net)
      : rockmoney()->parse(0);
    return [
      'variation' => $this->stringFromOptions($options),
      'choices' => $choices,
      'options' => $options,
      'label' => implode(' · ', array_map(fn($o) => $this->plain($o->label()), $choices)),
      'image' => $image,
      'net' => $net,
      'regularNet' => $regular,
      'savingsNet' => $savings,
    ];
  }

  /**
   * Cheapest bundle price (eg for "from" prices in listings)
   */
  public function fromPriceNet(): Money
  {
    $min = null;
    foreach ($this->combinations() as $combo) {
      if (!$min || $combo['net']->isLessThan($min)) $min = $combo['net'];
    }
    return $min ?: $this->basePriceNet();
  }

  public function basePriceNet(): Money
  {
    return $this->product->getFormatted(RockCommerce::field_net) ?: rockmoney()->parse(0);
  }

  protected function group(int $variationID): array|false
  {
    foreach ($this->groups() as $group) {
      if ($group['variation']->id === $variationID) return $group;
    }
    return false;
  }

  /**
   * Turn any variation string into the canonical bundle string
   *
   * Fixed options are added automatically, chosen options must be allowed.
   * Returns false if the combination is not valid.
   */
  public function normalizeVariation(?string $variation): string|false
  {
    $options = $this->optionsFromString((string)$variation);
    if ($options === false) return false;
    return $this->stringFromOptions($options);
  }

  /**
   * @return BundleOption[]|false
   */
  protected function optionsFromString(string $variation): array|false
  {
    if (!$this->isAvailable()) return false;

    // parse "pv:opt,opt-pv:opt" into [pv => [opt, opt]]
    $input = [];
    foreach (explode('-', $variation) as $pair) {
      if (!str_contains($pair, ':')) continue;
      [$key, $values] = explode(':', $pair, 2);
      $input[(int)$key] = array_map('intval', explode(',', $values));
    }

    $options = [];
    foreach ($this->groups() as $group) {
      $id = $group['variation']->id;
      if (count($group['options']) === 1) {
        // fixed option: may be omitted but must not be a different one
        $fixed = reset($group['options']);
        foreach ($input[$id] ?? [] as $optID) {
          if ($optID !== $fixed->id()) return false;
        }
        $options[] = $fixed;
        continue;
      }
      $chosen = null;
      foreach ($input[$id] ?? [] as $optID) {
        if (!array_key_exists($optID, $group['options'])) return false;
        if ($chosen) return false; // only one option per group
        $chosen = $group['options'][$optID];
      }
      if (!$chosen) return false;
      $options[] = $chosen;
    }
    return $options;
  }

  /**
   * Price of the bundle for the given variation string
   *
   * Invalid strings return the base price. Validation happens on
   * Cart::addItem() so items in the cart are always valid.
   */
  public function priceNet(?string $variation = ''): Money
  {
    $options = $this->optionsFromString((string)$variation);
    if ($options === false) return $this->basePriceNet();
    return $this->priceFromOptions($options);
  }

  /**
   * @param BundleOption[] $options
   */
  protected function priceFromOptions(array $options): Money
  {
    $price = $this->basePriceNet();
    foreach ($options as $o) $price = $price->plus($o->surcharge);
    return $price;
  }

  /**
   * Problems that make the bundle not buyable
   * Used for the backend warning and for availability checks.
   * @return string[]
   */
  public function ___problems(): array
  {
    $problems = [];
    if (!count($this->items())) $problems[] = "Bundle has no components";
    $used = [];
    foreach ($this->items() as $item) {
      $product = $item->product();
      if (!$product) {
        $problems[] = "A component points at a product that no longer exists";
        continue;
      }
      if (in_array($product->id, $used)) {
        $problems[] = "{$product->title} is used twice - use the amount field instead";
      }
      $used[] = $product->id;
      if ($product->id === $this->product->id) {
        $problems[] = "A bundle can not contain itself";
      }
      if ($product->isBundle()) {
        $problems[] = "{$product->title}: bundles can not contain other bundles";
      }
      if ($this->isSold($product)) $problems[] = "{$product->title} is sold out";
      foreach ($item->groups() as $group) {
        $title = $group['variation']->title();
        if ($group['required'] && !$group['configured']) {
          $problems[] = "{$product->title}: no option allowed for required variation \"$title\"";
        }
        if ($group['configured'] && !count($group['options'])) {
          $problems[] = "{$product->title}: allowed options for \"$title\" are unavailable or no longer offered";
        }
      }
    }
    return array_values(array_unique($problems));
  }

  /**
   * Is the given component sold out?
   * Returns false by default - hook this method to plug in your shop's
   * stock logic, eg:
   *
   * $wire->addHookAfter('Bundle::isSold', function($event) {
   *   $event->return = $event->arguments(0)->sold();
   * });
   */
  public function ___isSold(Page $product): bool
  {
    return false;
  }

  /**
   * @param BundleOption[] $options
   */
  protected function regularFromOptions(array $options): Money
  {
    $total = rockmoney()->parse(0);
    foreach ($this->items() as $item) {
      $chosen = [];
      foreach ($options as $o) {
        if ($o->item->id !== $item->id) continue;
        $chosen[$o->variation->id] = $o->id();
      }
      $total = $total->plus($item->regularNet($chosen));
    }
    return $total;
  }

  /**
   * @param BundleOption[] $options
   */
  protected function stringFromOptions(array $options): string
  {
    return implode('-', array_map(
      fn(BundleOption $o) => $o->variation->id . ':' . $o->id(),
      $options,
    ));
  }

  /**
   * Rows for the cart, checkout, mails and order snapshot
   *
   * Same format as RockCommerce::variationTableData():
   * [
   *   ['variation' => '1× Blechzille', 'options' => []],
   *   ['variation' => '1× Torqeedo Travel', 'options' => ['Schaftlänge: Kurz']],
   * ]
   */
  public function tableData(?string $variation = ''): array
  {
    $options = $this->optionsFromString((string)$variation) ?: [];
    $rows = [];
    foreach ($this->items() as $item) {
      $product = $item->product();
      $opts = [];
      foreach ($options as $o) {
        if ($o->item->id !== $item->id) continue;
        $opts[] = $this->plain($o->variation->title()) . ": " . $this->plain($o->label());
      }
      $name = $product
        ? $this->plain($product->getUnformatted('title'))
        : 'Produkt nicht verfügbar';
      $rows[] = [
        'variation' => $item->amount() . "× " . $name,
        'options' => $opts,
      ];
    }
    return $rows;
  }

  /**
   * Plain text for templates that escape on output.
   * Page titles are entity-encoded by TextformatterEntities.
   */
  protected function plain(mixed $value): string
  {
    return $this->wire()->sanitizer->unentities(trim((string)$value));
  }

  /**
   * AlpineJS attributes for the RcBundle component
   * $variation: preselected variation string (eg of a combination)
   */
  public function rcAttributes(string $variation = ''): string
  {
    $product = $this->product;
    return rockcommerce()->attrs('RcBundle', "
      rc-pid={$product->id}
      rc-variation='$variation'
      rc-minamount='{$product->minamount()}'
      rc-maxamount='{$product->maxamount()}'
    ");
  }
}
