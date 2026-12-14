<?php

namespace RockCommerce;

use ProcessWire\HookEvent;
use ProcessWire\Page;
use ProcessWire\RepeaterPage;
use ProcessWire\RockCommerce;
use RockMoney\Money;

use function ProcessWire\rockmoney;
use function ProcessWire\wire;

/**
 * One component of a bundle (repeater item of rockcommerce_bundleitems)
 *
 * Allowed options are stored as JSON in rockcommerce_bundleoptions:
 * {
 *   "<productVariationID>": {
 *     "<optionID>": {"price": "100", "label": "M", "image": 2}
 *   }
 * }
 * Every option listed is allowed. price is the surcharge on top of the
 * bundle's base price, label and image are optional display overrides.
 */
class BundleItem extends RepeaterPage
{
  const field = RockCommerce::field_bundleitems;

  public function init(): void
  {
    wire()->addHookProperty('Page::bundleItemLabel', function (HookEvent $event) {
      $item = $event->object;
      if (!$item instanceof self) return;
      $product = $item->product();
      if (!$product) return $event->return = 'Neue Komponente';
      $event->return = $item->amount() . "× " . $product->title;
    });
  }

  public function amount(): int
  {
    return max(1, (int)$this->getFormatted(RockCommerce::field_amount));
  }

  /**
   * Raw option config from the JSON field
   */
  public function config(): array
  {
    $json = json_decode((string)$this->getUnformatted(RockCommerce::field_bundleoptions), true);
    return is_array($json) ? $json : [];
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
   *   'options' => [optionID => BundleOption],  // allowed + still offered
   * ]
   */
  public function groups(): array
  {
    $product = $this->product();
    if (!$product) return [];
    $config = $this->config();
    $groups = [];
    foreach ($product->variations() as $variation) {
      if (!$variation instanceof ProductVariation) continue;
      $allowed = $config[$variation->id] ?? [];
      if (!is_array($allowed)) $allowed = [];
      $options = [];
      // iterate the product's options to keep sort order and to drop
      // options that are no longer offered by the component
      foreach ($variation->options() ?: [] as $opt) {
        $id = $opt->option->id;
        if (!array_key_exists($id, $allowed)) continue;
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
        'options' => $options,
      ];
    }
    return $groups;
  }

  public function product(): Page|false
  {
    $p = $this->getFormatted(RockCommerce::field_product);
    if (!$p instanceof Page || !$p->id) return false;
    if (!$p->isProduct) return false;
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
