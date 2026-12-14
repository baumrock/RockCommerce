<?php

namespace ProcessWire;

return [
  'type' => 'FieldtypeRepeater',
  'label' => 'Bundle-Komponenten',
  'icon' => 'cubes',
  'notes' => 'Hat dieses Feld Einträge, ist das Produkt ein Bundle: Es wird als eine Warenkorb-Position verkauft. Preis = Nettopreis des Produkts + Aufpreise der gewählten Optionen.',
  'fields-' => [
    RockCommerce::field_product => [
      'columnWidth' => 75,
    ],
    RockCommerce::field_amount => [
      'columnWidth' => 25,
      'notes' => 'Empty = 1',
    ],
    RockCommerce::field_bundleoptions,
  ],
  'repeaterTitle' => '{bundleItemLabel}',
  'familyFriendly' => true,
  'repeaterDepth' => 0,
  'repeaterCollapse' => '0',
  'repeaterAddLabel' => 'Komponente hinzufügen',
  'columnWidth' => 100,
];
