<?php

namespace RockCommerce;

use ProcessWire\InputfieldWrapper;
use ProcessWire\NullPage;
use ProcessWire\Page;
use ProcessWire\RockCommerce;
use ProcessWire\WireData;
use ProcessWire\WireException;
use RockMigrations\MagicPage;
use RockMoney\Money;

use function ProcessWire\rockcommerce;
use function ProcessWire\rockmigrations;
use function ProcessWire\rockmoney;
use function ProcessWire\wire;

class Cart extends Page
{
  use MagicPage;

  private $cachedItems;

  public function addItem(
    string|int|Page $product,
    ?int $amount = null,
    ?string $variation = null,
  ): Item {
    if ($amount !== null && $amount <= 0) {
      throw new WireException('Item amount must be greater than zero');
    }
    if (!$amount) $amount = 1;
    $product = rockcommerce()->getProduct($product);
    if (!$product) throw new WireException('Not a valid product');
    $amount = rockcommerce()->normalizeProductAmount($product, $amount);

    // bundles: only allowed combinations, fixed options are added
    if ($bundle = $product->bundle()) {
      if (!$bundle->isAvailable()) {
        throw new WireException('This bundle is currently not available');
      }
      $variation = $bundle->normalizeVariation($variation);
      if ($variation === false) {
        throw new WireException('Invalid bundle configuration');
      }
    } else {
      // regular products: block options marked "derzeit nicht verfügbar"
      $product->assertVariationBuyable($variation);
    }

    // try to find existing item
    $item = $this->item($product, $variation);
    // bd($item, 'item in additem');
    if ($item) {
      // increase amount
      $item->of(false);
      $item->setAmount($item->amount() + $amount);
    } else {
      // create new item
      $item = new Item($this);
      $item->set(RockCommerce::field_product, $product);
      $item->set(RockCommerce::field_amount, $amount);
      $item->set(RockCommerce::field_variationstr, $variation);
    }
    $item->save();

    // $this->wire->session->rcAddedAmount = $amount;
    // $this->wire->session->rcAddedProduct = $product->id;
    $item->addedAmount = $amount;

    return $item;
  }

  public function createOrder(
    string $subject = '',
    string $email = '',
    array $pageProperties = [],
    array $details = [],
  ): Order {

    $_details = ['cartData' => $this->getJsonArray()];
    $mergedDetails = array_merge($_details, $details);

    $order = rockcommerce()->createOrder(
      subject: $subject,
      net: $this->totalNet(),
      vat: $this->totalVat(),
      total: $this->totalGross(),
      email: $email,
      pageProperties: $pageProperties,
      details: $mergedDetails,
    );
    return $order;
  }

  public function editForm(InputfieldWrapper $form): void
  {
    $form->process->headline("Cart #" . $this->name);
    $rm = rockmigrations();

    // modify items field
    // $f = $form->get(self::field_items);
    // if ($f) {
    //   if ($this->items()->count()) {
    //     if ($this->wire->user->isSuperuser()) {
    //       $f->notes = "<a href='/rc/show-cart?id={$this->name}'>Show this cart on the frontend</a>";
    //       $f->entityEncodeText = false;
    //     }
    //   } else {
    //     $form->insertBefore($rm->inputfield([
    //       'type' => 'markup',
    //       'label' => $f->label,
    //       'icon' => $f->icon,
    //       'value' => "<div class='uk-alert uk-alert-primary uk-margin-remove uk-text-center'>This cart is empty.</div>",
    //     ]), $f);
    //     $form->remove($f);
    //   }
    // }

    // add info field
    if ($f = $form->get(RockCommerce::field_order)) {
      $f->columnWidth = 50;
      $form->insertBefore($rm->inputfield([
        'type' => 'markup',
        'label' => 'Info',
        'icon' => 'info',
        'value' => "Created: " . date("d.m.Y H:i:s", $this->created) . "<br>"
          . "Modified: " . date("d.m.Y H:i:s", $this->modified()),
        'columnWidth' => 50,
      ]), $f);
    }
  }

  /**
   * Array data used for AJAX calls and to store as persistent data
   * on the order page.
   */
  public function ___getJsonArray(): array
  {
    return [
      'id' => $this->name,
      'count' => $this->itemsCount(),
      'items' => $this->items()->getJsonArray(),
      'addedAmount' => $this->addedAmount,

      // item prices
      'itemsNet' => $this->itemsNet()->format(),
      'itemsVat' => $this->itemsVat()->format(),
      'itemsGross' => $this->itemsGross()->format(),

      // shipping prices
      'shippingNet' => $this->shippingNet()->format(),
      'shippingVat' => $this->shippingVat()->format(),
      'shippingGross' => $this->shippingGross()->format(),

      // final prices (all items + shipping + coupons)
      'totalNet' => $this->totalNet()->format(),
      'totalVat' => $this->totalVat()->format(),
      'totalGross' => $this->totalGross()->format(),
    ];
  }

  public function getJsonData(): WireData
  {
    return (new WireData())->setArray($this->getJsonArray());
  }

  public function getItem(int|string|Page $id): Item|NullPage
  {
    return wire()->pages->get([
      'parent' => $this,
      'id' => (string)$id,
    ]);
  }

  public function item(
    int|string|Page $product,
    ?string $variation = null,
  ): Page|false {
    // create selector as string
    // this is to make it match pipes in the value and not treat them as OR
    $selector = [
      'parent' => (string)$this,
      RockCommerce::field_product => (string)$product,
    ];
    if ($variation) $selector[RockCommerce::field_variationstr] = $variation;
    // bd($selector, 'item selector');
    $item = wire()->pages->get($selector);
    if (!$item->id) return false;
    return $item;
  }

  /**
   * Get all cart items
   * NOTE: include=all to make sure array contains items also for guest users!
   */
  public function items(): ItemsArray
  {
    if ($this->cachedItems) return $this->cachedItems;
    $this->cachedItems = (new ItemsArray())
      ->import($this->children('include=all'));
    return $this->cachedItems;
  }

  /**
   * Get total number of items in the cart
   *
   * This is different than $cart->items()->count() as it will also
   * take every items's amount into account.
   */
  public function itemsCount(): int
  {
    $total = 0;
    foreach ($this->items() as $item) {
      $total += $item->amount();
    }
    return $total;
  }

  /**
   * Total of all items (without shipping or coupons)
   */
  public function itemsGross(): Money
  {
    $total = rockmoney()->parse(0);
    foreach ($this->items() as $item) {
      $total = $total->plus($item->totalGross());
    }
    return $total;
  }

  /**
   * Total of all items (without shipping or coupons)
   */
  public function itemsNet(): Money
  {
    $total = rockmoney()->parse(0);
    foreach ($this->items() as $item) {
      $total = $total->plus($item->totalNet());
    }
    return $total;
  }

  /**
   * Minimalistic HTML table of items to be used in the checkout summary
   * or order confirmation email. Use hooks to modify to your needs!
   *
   * $wire->addHookBefore('Cart::itemsTable', function(HookEvent $event) {
   *   $event->replace = true;
   *   $cart = $event->object;
   *   $event->return = "modified table";
   * });
   */
  public function ___itemsTable(): string
  {
    $str = "<table class='uk-table uk-table-small uk-table-striped'>";
    foreach ($this->items() as $item) {
      $str .= "<tr>";
      $str .= "<td>
        <div><strong>{$item->product()->title}</strong></div>
        <div>{$item->variationList()}</div>
        <div>{$item->amount()}x {$item->itemNet()}</div>
      </td>";
      $str .= "</tr>";
    }
    $str .= "</table>";
    return $str;
  }

  /**
   * Total of all items (without shipping or coupons)
   */
  public function itemsVat(): Money
  {
    $total = rockmoney()->parse(0);
    foreach ($this->items() as $item) {
      $total = $total->plus($item->totalVat());
    }
    return $total;
  }

  /**
   * Get modified timestamp of this cart
   */
  public function modified(): int
  {
    $pages = $this->items()->add($this);
    return $pages->sort("modified")->last()->modified;
  }

  public function onCreate(): void
  {
    // set random pagename
    $this->name = $this->wire->pages->names->uniqueRandomPageName([
      'page' => rockcommerce()->cartsPage(),
      'min' => 10,
      'max' => 20,
    ]);
  }

  public function pageListLabel()
  {
    return date("Y-m-d H:i:s", $this->created) . " - " . $this->name;
  }

  public function refreshItems(): void
  {
    $this->cachedItems = false;
  }

  /**
   * Reset cart (create a new one instead)
   * @return void
   */
  public function reset(): void
  {
    wire()->session->remove(RockCommerce::session_cart);
    wire()->session->remove(RockCommerce::session_cart_token);
  }

  public function ___shippingNet(): Money
  {
    return rockmoney()->parse(0);
  }

  public function shippingVat(): Money
  {
    return $this->shippingNet()->times($this->taxrate());
  }

  public function shippingGross(): Money
  {
    return $this->shippingNet()->plus($this->shippingVat());
  }

  public function setTaxID(int|string $id): bool
  {
    $taxrate = wire()->pages->get([
      'id' => $id,
      'template' => RockCommerce::template_taxrate,
      'parent' => rockcommerce()->taxratesPage(),
    ]);
    if (!$taxrate->id || !$taxrate instanceof Taxrate) return false;
    if (!rockcommerce()->allowTaxrateForCart($this, $taxrate)) return false;
    $this->setAndSave(RockCommerce::field_taxid, $taxrate);
    return true;
  }

  /**
   * Minimalistic summary of the cart
   * To be used in the checkout summary or order confirmation email.
   * Use hooks or RockFrontend's domtools to modify the output.
   */
  public function ___summary(): string
  {
    return "<table>
      <tr class='items'>
        <td>Subtotal</td>
        <td>{$this->itemsNet()}</td>
      </tr>
      <tr class='shipping'>
        <td>Shipping</td><td>{$this->shippingNet()}</td>
      </tr>
      <tr class='vat'>
        <td>VAT</td>
        <td>{$this->totalVat()}</td>
      </tr>
      <tr class='total'>
        <td>Total</td>
        <td>{$this->totalGross()}</td>
      </tr>
    </table>";
  }

  public function taxID(): int
  {
    return (int)$this->getFormatted(RockCommerce::field_taxid . ".first")?->id;
  }

  /**
   * Return taxrate, eg 0.2 for 20%
   */
  public function taxrate(): float
  {
    $taxPage = wire()->pages->get($this->taxID());
    if (!$taxPage instanceof Taxrate) return 0;
    return $taxPage->taxrate();
  }

  public function ___totalNet(): Money
  {
    return $this->itemsNet()->plus($this->shippingNet());
  }

  public function totalVat(): Money
  {
    return $this->totalNet()->times($this->taxrate());
  }

  public function totalGross(): Money
  {
    return $this->totalNet()->plus($this->totalVat());
  }
}
