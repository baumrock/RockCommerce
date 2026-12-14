<?php

namespace RockCommerce;

use ProcessWire\WireData;
use RockMoney\Money;

/**
 * An option that is allowed in a bundle for one of its components
 */
class BundleOption extends WireData
{
  public function __construct(
    public BundleItem $item,
    public ProductVariation $variation,
    public VariationOption $option,
    public Money $surcharge,
    public string $label = '',
    public int $image = 0,
  ) {
    parent::__construct();
  }

  public function id(): int
  {
    return (int)$this->option->option->id;
  }

  /**
   * Label shown on the frontend (label override or option title)
   */
  public function label(): string
  {
    return $this->label ?: (string)$this->option->title;
  }

  public function title(): string
  {
    return (string)$this->option->title;
  }
}
