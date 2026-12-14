<?php

namespace ProcessWire;

use RockCommerce\BundleItem;
use RockCommerce\ProductVariation;

/**
 * Inputfield to choose the allowed options of a bundle component
 *
 * Stores JSON like this (see BundleItem::config()):
 * {"<productVariationID>": {"<optionID>": {"price": "100", "label": "", "image": 0}}}
 *
 * @author Bernhard Baumrock
 * @license COMMERCIAL DO NOT DISTRIBUTE
 * @link https://www.baumrock.com
 */
class InputfieldRcBundleOptions extends InputfieldTextarea
{

  public static function getModuleInfo()
  {
    return [
      'title' => 'RcBundleOptions Inputfield',
      'version' => json_decode(file_get_contents(__DIR__ . '/package.json'))->version,
      'summary' => 'Allowed options of RockCommerce bundle components',
      'icon' => 'check-square-o',
      'requires' => [
        'RockCommerce',
      ],
    ];
  }

  protected function config(): array
  {
    $json = json_decode((string)$this->value, true);
    return is_array($json) ? $json : [];
  }

  public function ___render()
  {
    $item = $this->hasPage;
    if (!$item instanceof BundleItem) {
      return "<p>This field only works inside the bundle items repeater.</p>";
    }
    $product = $item->product();
    if (!$product) {
      return "<p class='uk-text-muted'>Bitte zuerst ein Produkt wählen und speichern.</p>";
    }

    $variations = [];
    foreach ($product->variations() as $v) {
      if ($v instanceof ProductVariation) $variations[] = $v;
    }
    if (!count($variations)) {
      return "<p class='uk-text-muted'>Dieses Produkt hat keine Variationen.</p>"
        . $this->marker();
    }

    $name = $this->attr('name');
    $config = $this->config();
    $sanitizer = $this->wire->sanitizer;
    $out = $this->marker();
    foreach ($variations as $variation) {
      $allowed = $config[$variation->id] ?? [];
      $required = $variation->minoptions() > 0
        ? " <span class='uk-text-danger uk-text-small'>(Pflicht: mind. 1 Option erlauben)</span>"
        : " <span class='uk-text-muted uk-text-small'>(optional: keine Option = nicht enthalten)</span>";
      $out .= "<h4 class='uk-margin-small-bottom uk-margin-small-top'>"
        . $sanitizer->entities($variation->title()) . "$required</h4>";
      $out .= "<table class='uk-table uk-table-small uk-table-divider uk-margin-remove-top'>
        <thead><tr>
          <th style='width:40px'></th>
          <th>Option</th>
          <th class='uk-text-right'>Preis Produkt</th>
          <th style='width:130px'>Aufpreis Bundle (netto)</th>
          <th>Label (optional)</th>
          <th style='width:90px'>Bild-Nr.</th>
        </tr></thead><tbody>";
      foreach ($variation->options() ?: [] as $opt) {
        $id = $opt->option->id;
        $conf = $allowed[$id] ?? null;
        $checked = is_array($conf) ? 'checked' : '';
        // flat keys because WireInputData only supports one array level
        $prefix = "{$name}[{$variation->id}:$id";
        $price = $sanitizer->entities((string)($conf['price'] ?? ''));
        $label = $sanitizer->entities((string)($conf['label'] ?? ''));
        $image = (int)($conf['image'] ?? 0) ?: '';
        $title = $sanitizer->entities((string)$opt->title);
        $out .= "<tr>
          <td><input class='uk-checkbox' type='checkbox' name='{$prefix}:on]' value='1' $checked></td>
          <td>$title</td>
          <td class='uk-text-right uk-text-muted'>+ {$opt->price}</td>
          <td><input class='uk-input uk-form-small' type='text' name='{$prefix}:price]' value='$price' placeholder='0'></td>
          <td><input class='uk-input uk-form-small' type='text' name='{$prefix}:label]' value='$label'></td>
          <td><input class='uk-input uk-form-small' type='number' min='0' name='{$prefix}:image]' value='$image'></td>
        </tr>";
      }
      $out .= "</tbody></table>";
    }
    return $out;
  }

  /**
   * Hidden marker so that processInput knows the table was rendered
   * (unchecking all options must clear the config)
   */
  protected function marker(): string
  {
    return "<input type='hidden' name='{$this->attr('name')}[_]' value='1'>";
  }

  public function ___renderValue()
  {
    return "<pre>" . $this->wire->sanitizer->entities((string)$this->value) . "</pre>";
  }

  public function ___processInput(WireInputData $input)
  {
    $posted = $input->get($this->attr('name'));
    if (!is_array($posted) || !array_key_exists('_', $posted)) return $this;
    unset($posted['_']);

    // group flat keys "varID:optID:prop" by option
    $rows = [];
    foreach ($posted as $key => $val) {
      $parts = explode(':', (string)$key);
      if (count($parts) !== 3) continue;
      [$varID, $optID, $prop] = $parts;
      $rows[(int)$varID][(int)$optID][$prop] = $val;
    }

    $config = [];
    foreach ($rows as $varID => $options) {
      foreach ($options as $optID => $data) {
        if (empty($data['on'])) continue;
        $price = str_replace(',', '.', trim((string)($data['price'] ?? '')));
        $config[$varID][$optID] = [
          'price' => is_numeric($price) ? $price : '',
          'label' => $this->wire->sanitizer->text($data['label'] ?? ''),
          'image' => max(0, (int)($data['image'] ?? 0)),
        ];
      }
    }

    $json = count($config) ? json_encode($config) : '';
    if ($json !== (string)$this->value) {
      $this->value = $json;
      $this->trackChange('value');
    }
    return $this;
  }
}
