<?php

namespace ProcessWire;

return [
  'type' => 'textarea',
  'label' => 'Bundle-Komponenten',
  'icon' => 'cubes',
  'inputfieldClass' => 'InputfieldRcBundle',
  'rows' => 8,
  'notes' => 'Komponenten machen dieses Produkt zum Bundle: eine Warenkorb-Position. Der Preis ist der Nettopreis dieses Produkts plus die Aufpreise. Warnungen blockieren das Speichern nicht; das Bundle ist dann nicht kaufbar.',
  'columnWidth' => 100,
];
