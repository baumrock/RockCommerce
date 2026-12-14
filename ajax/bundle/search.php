<?php

namespace ProcessWire;

use RockCommerce\BundleEditor;

if (!$user->isLoggedin() || !$user->hasPermission('page-edit')) {
  return RockFrontend::ajax_noaccess;
}

return BundleEditor::search(
  (string)$input->get('q'),
  (int)$input->get('exclude'),
);
