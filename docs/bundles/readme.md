# Bundles

A bundle sells several products together as **one cart item** at a package price. Example: a boat + an outboard motor (short shaft only) + a battery the customer can choose (S/M/L).

Bundles build on [product variations](../product-variations/): for every component you decide which of its variation options are allowed in the bundle.

## Setup

The fields are created automatically on install/migrate:

- `rockcommerce_bundleitems` – repeater with the components of the bundle
- `rockcommerce_bundleoptions` – allowed options of one component (inside the repeater)

Add `rockcommerce_bundleitems` to your product template:

```php
rockmigrations()->addFieldToTemplate(
  RockCommerce::field_bundleitems,
  'product',
  RockCommerce::field_variations, // insert after
);
```

Any product that has items in this field is a bundle (`$product->isBundle()`).

## Configuring a bundle

1. Create a regular product page and set its net price (`rockcommerce_net`). This is the **base package price**.
2. Add a component for every product of the bundle (product + amount). Save the page.
3. For every variation of the component, tick the allowed options:
   - **one** option allowed → the option is fixed (eg "short shaft")
   - **several** options allowed → the customer chooses one of them
   - **no** option allowed → the variation is not part of the bundle. This is only allowed for variations with no minimum (`min` empty or 0), otherwise the bundle is not buyable and the page editor shows an error.
4. Optionally set per option:
   - **Surcharge** (net) that is added to the base package price
   - **Label** that is shown instead of the option title (eg "M – day trip")
   - **Image number** (1-based) of the bundle's images to show for this option

The price of a bundle is `base price + surcharges of all chosen options`. Percentage discounts (discount pages) apply to bundles just like to any other product when the bundle page is selected.

## Availability

A bundle is not buyable if one of these is true (see `$bundle->problems()`):

- a component is sold out (`Bundle::isSold()`, hook it to plug in your stock logic)
- a required variation has no allowed option
- the allowed options of a variation are no longer offered by the component product
- a component is used twice (use the amount instead) or is a bundle itself

Options that are removed from a component product simply disappear from the bundle (and so do the combinations that used them).

```php
// example: use the "sold" checkbox of your products
$wire->addHookAfter('Bundle::isSold', function (HookEvent $event) {
  $product = $event->arguments(0);
  if ($product->sold()) $event->return = true;
});
```

## Cart, checkout and orders

`Cart::addItem()` validates every bundle: only allowed combinations are accepted, fixed options are added automatically and the variation string is normalized. Invalid combinations throw a `WireException` (the `/cart/add` endpoint returns `['error' => ...]`).

The components are returned by `$item->variationTableData()` (one row per component), so they show up in the cart, in `$cart->itemsTable()`, in `$item->variationList()` (mails) and in the order details snapshot (`cartData`) without any extra code. `$item->isBundle()` tells you whether a cart item is a bundle.

## API

```php
$bundle = $product->bundle(); // RockCommerce\Bundle or false
$bundle->isAvailable();       // bool
$bundle->problems();          // string[]
$bundle->combinations();      // all buyable combinations, see below
$bundle->fromPriceNet();      // cheapest combination (eg for listings)
$bundle->priceNet($variation);
$bundle->normalizeVariation($variation); // canonical string or false
$bundle->tableData($variation);          // rows for cart/mails
```

Every combination is an array like this:

```php
[
  'variation' => '24921:6810-24959:7013', // send this to the cart
  'choices' => [BundleOption, ...],       // options the customer chose
  'options' => [BundleOption, ...],       // all options (fixed + chosen)
  'label' => 'Akku 1080 Wh',              // labels of the chosen options
  'image' => 2,                           // image number override or 0
  'net' => Money,                         // bundle price
  'regularNet' => Money,                  // sum of the regular component prices
  'savingsNet' => Money,                  // regularNet - net (never negative)
]
```

## Listing all combinations with direct add-to-cart

On a landing page you can show one card per combination (eg 3 batteries = 3 cards) that adds the bundle directly to the cart, without the product page. Use the `RcBundle` Alpine component via `$bundle->rcAttributes($variation)`:

```latte
{var $bundle = $product->bundle()}
<div n:if="$bundle && $bundle->isAvailable()" class="grid">
  <article n:foreach="$bundle->combinations() as $combo" {$bundle->rcAttributes($combo['variation'])|noescape}>
    <h3>{$product->title}</h3>
    <p n:if="$combo['label']">{$combo['label']}</p>

    {* components *}
    <ul>
      <li n:foreach="$bundle->tableData($combo['variation']) as $row">
        {$row['variation']} {implode(', ', $row['options'])}
      </li>
    </ul>

    {* prices are net - add taxes if your shop shows gross prices *}
    <strong>{$combo['net']}</strong>
    <s n:if="$combo['savingsNet']->getFloat() > 0">{$combo['regularNet']}</s>

    {* amount + add to cart *}
    <button @click="minus">-</button>
    <input type="number" x-model.number="amount">
    <button @click="plus">+</button>
    <button @click.prevent="addToCart()">Add to cart</button>
  </article>
</div>
```

On a product page you can use one `RcBundle` component and switch the combination by setting its `variation` property:

```latte
{var $first = $bundle->combinations()[0]}
<div {$bundle->rcAttributes($first['variation'])|noescape}>
  <button
    n:foreach="$bundle->combinations() as $combo"
    @click="variation = '{$combo['variation']}'"
    :class="variation === '{$combo['variation']}' && 'active'"
  >{$combo['label']}</button>
  <button @click.prevent="addToCart()">Add to cart</button>
</div>
```

`RcBundle::addToCart` is hookable (`ProcessWire.addHookAfter("RcBundle::addToCart", ...)`) and `RcCart::itemAdded` fires after the item was added, just like for regular products.
