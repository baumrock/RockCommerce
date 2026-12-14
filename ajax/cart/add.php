<?php

namespace ProcessWire;

// access control
// nothing to do - anybody may add items to their cart

// get the current user's cart
$cart = rockcommerce()->cart();

// sanitize input
$pid       = (int)$input->pid;
$amount    = (int)$input->amount;
$variation = (string)rockcommerce()->sanitizeVariation($input->variation);
$taxID     = (int)$input->taxID;

// update taxID in cart
if (!$cart->setTaxID($taxID)) {
  return ['error' => 'Invalid tax rate for this cart'];
}

// product to add
$product = rockcommerce()->getProduct($pid);

// check if the product is valid
$error = ['error' => 'Not a valid product'];
if (!$product) return $error;
if (!$product->isProduct) return $error;

// add the product to the cart
// bundles throw an exception for invalid combinations
try {
  $item = $cart->addItem($product, $amount, $variation);
} catch (WireException $e) {
  return ['error' => $e->getMessage()];
}
return [
  'success'   => 1,
  'cart'      => $cart->getJsonArray(),
  'itemAdded' => $item->getJsonArray(),
];
