<?php

namespace RockCommerce;

use ProcessWire\Page;
use ProcessWire\RockCommerce;
use ProcessWire\Wire;
use RockMoney\Money;

use function ProcessWire\rockmoney;

/**
 * One component of a bundle, read from the bundle JSON on the product.
 *
 * Allowed options:
 * {
 *   "<productVariationID>": {
 *     "<optionID>": {"price": "100", "label": "M", "image": 2}
 *   }
 * }
 * Every option listed is allowed. price is the surcharge on top of the
 * bundle's base price, label and image are optional display overrides.
 *
 * Optional shop headings of choice groups: {"<productVariationID>": "Farbe Fender"}
 */
class BundleItem extends Wire
{
  public function __construct(
    public int $id,
    private ?Page $component,
    private int $amount,
    private array $optionConfig,
    private array $labels = [],
  ) {
    parent::__construct();
  }

  public function amount(): int
  {
    return max(1, $this->amount);
  }

  /**
   * Raw option config from the JSON
   */
  public function config(): array
  {
    return $this->optionConfig;
  }

  /**
   * Option groups of this component
   *
   * Returns one entry per variation of the component product:
   * [
   *   'item' => BundleItem,
   *   'variation' => ProductVariation,
   *   'required' => bool (minoptions > 0),
   *   'configured' => int (number of allowed options in the config),
   *   'label' => string (custom shop heading of this group or empty),
   *   'options' => [optionID => BundleOption],  // allowed + still offered
   * ]
   */
  public function groups(): array
  {
    $product = $this->product();
    if (!$product) return [];
    $config = $this->config();
    $groups = [];
    foreach ($product->variations() ?: [] as $variation) {
      if (!$variation instanceof ProductVariation) continue;
      $allowed = $config[$variation->id] ?? [];
      if (!is_array($allowed)) $allowed = [];
      $options = [];
      // iterate the product's options to keep sort order and to drop
      // options that are no longer offered by the component
      foreach ($variation->options() ?: [] as $opt) {
        $id = $opt->option->id;
        if (!array_key_exists($id, $allowed)) continue;
        // drop options marked unavailable on the component product
        if ($opt->isUnavailable()) continue;
        $conf = is_array($allowed[$id]) ? $allowed[$id] : [];
        $options[$id] = new BundleOption(
          item: $this,
          variation: $variation,
          option: $opt,
          surcharge: rockmoney()->parse((string)($conf['price'] ?? '') ?: 0),
          label: trim((string)($conf['label'] ?? '')),
          image: (int)($conf['image'] ?? 0),
        );
      }
      $groups[] = [
        'item' => $this,
        'variation' => $variation,
        'required' => $variation->minoptions() > 0,
        'configured' => count($allowed),
        'label' => trim((string)($this->labels[$variation->id] ?? '')),
        'options' => $options,
      ];
    }
    return $groups;
  }

  public function product(): Page|false
  {
    $p = $this->component;
    if (!$p instanceof Page || !$p->id) return false;
    if (empty($p->isProduct)) return false;
    return $p;
  }

  /**
   * Regular net price of this component (all units) for the given options
   * @param int[] $optionIDs keyed by ProductVariation id
   */
  public function regularNet(array $chosen): Money
  {
    $product = $this->product();
    if (!$product) return rockmoney()->parse(0);
    $parts = [];
    foreach ($chosen as $varID => $optID) $parts[] = "$varID:$optID";
    return $product->priceNet(implode('-', $parts))->times($this->amount());
  }
}
