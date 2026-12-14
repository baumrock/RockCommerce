<?php

namespace ProcessWire;

use RockCommerce\BundleEditor;

if (!$user->isLoggedin() || !$user->hasPermission('page-edit')) {
  return RockFrontend::ajax_noaccess;
}

$product = $pages->get((int)$input->get('id'));
$detail = BundleEditor::detail($product);
if (!$detail) return ['error' => 'Not a product'];
if ($detail['bundle']) return ['error' => 'Bundles cannot contain bundles'];
return $detail;
