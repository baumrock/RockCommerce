<?php

namespace ProcessWire;

use RockCommerce\BundleEditor;

/**
 * Alpine editor for RockCommerce bundles
 *
 * Stores JSON:
 * [{"product":123,"amount":1,"options":{"<variationID>":{"<optionID>":{"price":"","label":"","image":0}}},"labels":{"<variationID>":"Farbe Fender"}}]
 * labels are the shop headings of choice groups (optional, only set ones)
 *
 * @author Bernhard Baumrock
 * @license COMMERCIAL DO NOT DISTRIBUTE
 * @link https://www.baumrock.com
 */
class InputfieldRcBundle extends InputfieldTextarea
{
  private static bool $assetsSent = false;

  public static function getModuleInfo()
  {
    return [
      'title' => 'RcBundle Inputfield',
      'version' => json_decode(file_get_contents(__DIR__ . '/package.json'))->version,
      'summary' => 'Editor for RockCommerce bundle components',
      'icon' => 'cubes',
      'requires' => [
        'RockCommerce',
      ],
    ];
  }

  public function ___render()
  {
    $page = $this->hasPage;
    if (!$page instanceof Page || !$page->id) {
      return "<p class='uk-text-muted'>Der Editor steht auf der Produktseite zur Verfügung.</p>";
    }

    $name = $this->wire->sanitizer->entities($this->attr('name'));
    $value = $this->wire->sanitizer->entities(
      BundleEditor::encode(BundleEditor::decode($page->getUnformatted(RockCommerce::field_bundle))),
    );
    $state = json_encode(
      BundleEditor::state($page),
      JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
    );

    $assets = '';
    if (!self::$assetsSent) {
      self::$assetsSent = true;
      $base = $this->wire->config->urls->siteModules . 'RockCommerce/lib/';
      $js = filemtime(__DIR__ . '/lib/InputfieldRcBundle.js');
      $assets = "<script defer src='{$base}InputfieldRcBundle.js?v=$js'></script>"
        . "<script defer src='{$base}alpine.min.js?v=3'></script>";
    }

    return <<<HTML
<div class="rc-bundle-editor" x-data="rcBundleEditor" x-cloak>
  <style>
    .rc-bundle-editor { color: #444; font-size: 14px; }
    .rc-bundle-editor [x-cloak] { display: none !important; }
    .rc-bundle-editor button { font-family: inherit; }
    .rc-bundle-editor .uk-checkbox { margin: 0; }
    .rc-bundle-editor label.rc-opt { display: grid; font-weight: 400; }
    .rc-bundle-editor label.rc-amount { display: flex; font-weight: 500; }
    .rc-bundle-editor label.rc-field { display: flex; font-weight: 400; }
    .rc-bundle-editor .rc-amount input.uk-input { width: 4.25rem; flex: 0 0 4.25rem; }
    .rc-bundle-editor .rc-field .uk-input { width: 100%; }
    .rc-banner, .rc-problems { border-radius: 8px; padding: 8px 12px; font-size: 13px; line-height: 1.45; }
    .rc-banner { background: #fff6f6; border: 1px solid #f3c9c9; color: #8f1d1d; margin: 0 0 12px; }
    .rc-problems { background: #fff6f6; color: #8f1d1d; margin: 0 0 12px; }
    .rc-problems p { margin: 0; }
    .rc-problems p + p { margin-top: 2px; }
    .rc-card { border: 1px solid #e6e6e6; border-radius: 8px; background: #fff; padding: 12px 14px 10px; margin: 0 0 10px; }
    .rc-card.is-dragging { opacity: .45; }
    .rc-head { display: flex; align-items: center; gap: 8px; }
    .rc-grip { cursor: grab; border: 0; background: transparent; color: #b5b5b5; padding: 4px; line-height: 0; border-radius: 4px; }
    .rc-grip:hover { color: #555; background: #f4f4f4; }
    .rc-grip:active { cursor: grabbing; }
    .rc-title { flex: 1; min-width: 0; font-weight: 600; color: #222; font-size: 15px; line-height: 1.3; }
    .rc-amount { display: flex; align-items: center; gap: 6px; margin: 0; color: #777; font-size: 12px; font-weight: 500; white-space: nowrap; }
    .rc-amount input { width: 4.25rem; text-align: center; }
    .rc-actions { display: flex; align-items: center; }
    .rc-link, .rc-add { text-transform: none !important; letter-spacing: 0 !important; }
    .rc-link { background: none; border: 0; padding: 4px 8px; font-size: 13px; font-weight: 500; color: #666; border-radius: 4px; cursor: pointer; }
    .rc-link:hover { background: #f4f4f4; color: #222; }
    .rc-link.is-danger { color: #c62828; }
    .rc-link.is-danger:hover { background: #fff1f1; color: #b71c1c; }
    .rc-search { position: relative; margin-top: 10px; }
    .rc-results { margin-top: 6px; background: #fff; border: 1px solid #eee; border-radius: 8px; max-height: 220px; overflow: auto; padding: 4px; }
    .rc-results button { display: flex; width: 100%; align-items: center; gap: 8px; text-align: left; background: transparent; border: 0; border-radius: 6px; padding: 8px 10px; color: #222; font-size: 14px; cursor: pointer; }
    .rc-results button:hover { background: #f6f6f6; }
    .rc-sold { margin-left: auto; font-size: 11px; font-weight: 600; color: #9a6700; background: #fff4e5; border-radius: 999px; padding: 1px 7px; }
    .rc-hint, .rc-note { margin: 6px 0 0; font-size: 12px; color: #888; line-height: 1.4; }
    .rc-var { padding-top: 10px; margin-top: 10px; border-top: 1px solid #f0f0f0; }
    .rc-var-head { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 2px; }
    .rc-var-title { font-size: 13px; font-weight: 600; color: #333; }
    .rc-pill { font-size: 11px; font-weight: 600; line-height: 1.4; padding: 2px 8px; border-radius: 999px; background: #f2f2f2; color: #666; white-space: nowrap; }
    .rc-pill.is-ok { background: #e8f6ee; color: #1b7f4a; }
    .rc-pill.is-warn { background: #fff4e5; color: #9a6700; }
    .rc-pill.is-mute { background: #f3f3f3; color: #888; font-weight: 500; }
    .rc-opt { display: grid; grid-template-columns: 16px minmax(0, 1fr) auto; column-gap: 8px; align-items: center; min-height: 32px; margin: 0; cursor: pointer; }
    .rc-opt-name { color: #222; }
    .rc-opt-price { color: #888; font-variant-numeric: tabular-nums; font-size: 13px; white-space: nowrap; }
    .rc-extra { margin: 4px 0 8px; padding: 10px 12px; background: #fafafa; border: 1px solid #eee; border-radius: 8px; }
    .rc-bundle-editor .uk-input::placeholder { color: #b0b0b0; opacity: 1; }
    .rc-extra-grid { display: grid; grid-template-columns: 8.5rem minmax(0, 1fr); gap: 10px; }
    .rc-field { display: flex; flex-direction: column; gap: 4px; min-width: 0; margin: 0; }
    .rc-field > span, .rc-extra .rc-label { font-size: 11px; font-weight: 600; color: #777; }
    .rc-thumbs { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; }
    .rc-thumb { border: 1px solid #e0e0e0; padding: 0; background: #fff; border-radius: 6px; cursor: pointer; line-height: 0; overflow: hidden; }
    .rc-thumb.is-on { border-color: #e21d1d; box-shadow: 0 0 0 1px #e21d1d; }
    .rc-thumb img { display: block; height: 48px; width: auto; }
    .rc-add { display: inline-flex; align-items: center; gap: 6px; height: 34px; padding: 0 12px; border-radius: 6px; border: 1px solid #d9d9d9; background: #fff; color: #333; font-size: 13px; font-weight: 500; cursor: pointer; }
    .rc-add:hover { border-color: #bbb; background: #fafafa; }
    .rc-empty { border: 1px dashed #ddd; border-radius: 8px; padding: 16px; margin: 0 0 10px; color: #777; font-size: 13px; text-align: center; }
    .rc-group-label { margin: 0 0 8px; }
    .rc-group-label .rc-hint { margin: 4px 0 0; }
    @media (max-width: 720px) {
      .rc-head { flex-wrap: wrap; }
      .rc-title { flex-basis: calc(100% - 32px); }
      .rc-extra-grid { grid-template-columns: 1fr; }
    }
  </style>
  <script type="application/json" class="rc-bundle-state">$state</script>
  <textarea hidden name="$name" x-ref="value">$value</textarea>

  <div class="rc-banner" x-show="isBroken()" x-cloak>
    Dieses Bundle ist derzeit nicht kaufbar. Speichern ist trotzdem möglich.
  </div>

  <template x-if="!items.length">
    <div class="rc-empty">Keine Komponenten. Das Produkt wird normal verkauft.</div>
  </template>

  <template x-for="(item, idx) in items" :key="item.uid">
    <div class="rc-card" :class="dragFrom === idx && 'is-dragging'" @dragover="dragOver(\$event)" @drop="drop(idx, \$event)">
      <div class="rc-head">
        <button type="button" class="rc-grip" title="Ziehen zum Sortieren" draggable="true" @dragstart="dragStart(idx, \$event)">
          <svg width="10" height="16" viewBox="0 0 10 16" aria-hidden="true"><circle cx="2" cy="2" r="1.15" fill="currentColor"/><circle cx="8" cy="2" r="1.15" fill="currentColor"/><circle cx="2" cy="8" r="1.15" fill="currentColor"/><circle cx="8" cy="8" r="1.15" fill="currentColor"/><circle cx="2" cy="14" r="1.15" fill="currentColor"/><circle cx="8" cy="14" r="1.15" fill="currentColor"/></svg>
        </button>
        <div class="rc-title" x-text="item.detail ? item.detail.title : (item.missing ? 'Produkt fehlt' : 'Komponente wählen')"></div>
        <label class="rc-amount" x-show="item.product">
          Stückzahl
          <input class="uk-input uk-form-small" type="number" min="1" x-model.number="item.amount">
        </label>
        <div class="rc-actions">
          <button type="button" class="rc-link" x-show="item.product" @click="change(item)">Ändern</button>
          <button type="button" class="rc-link is-danger" @click="remove(idx)">Entfernen</button>
        </div>
      </div>

      <div class="rc-problems" x-show="problems(item).length || item.note" x-cloak>
        <template x-for="msg in problems(item)" :key="msg"><p x-text="msg"></p></template>
        <p x-show="item.note" x-text="item.note"></p>
      </div>

      <div class="rc-search" x-show="!item.product" @click.outside="item.results = []">
        <input class="uk-input" type="search" autocomplete="off" placeholder="Produkt suchen" x-model="item.query" @input="queueSearch(item)" @keydown.enter.prevent="item.results[0] && pick(item, item.results[0])">
        <div class="rc-results" x-show="item.results.length" x-cloak>
          <template x-for="hit in item.results" :key="hit.id">
            <button type="button" @click="pick(item, hit)">
              <span x-text="hit.title"></span>
              <span class="rc-sold" x-show="hit.sold">ausverkauft</span>
            </button>
          </template>
        </div>
        <p class="rc-hint" x-show="item.query.trim().length < 2">Mindestens zwei Buchstaben. Diese Seite und andere Bundles erscheinen nicht.</p>
      </div>

      <div x-show="item.product && item.detail">
        <p class="rc-note" x-show="!(item.detail && item.detail.variations && item.detail.variations.length)">Dieses Produkt hat keine Variationen.</p>
        <template x-for="variation in (item.detail ? item.detail.variations : [])" :key="variation.id">
          <div class="rc-var">
            <div class="rc-var-head">
              <div class="rc-var-title" x-text="variation.title"></div>
              <span class="rc-pill" :class="'is-' + status(item, variation).tone" :title="status(item, variation).hint" x-text="status(item, variation).label"></span>
            </div>
            <div class="rc-group-label" x-show="choiceCount(item, variation) > 1">
              <label class="rc-field">
                <span>Bezeichnung der Auswahl</span>
                <input class="uk-input uk-form-small" type="text" maxlength="120" :placeholder="variation.title" x-model="item.labels[variation.id]">
              </label>
              <p class="rc-hint">Überschrift dieses Auswahlfelds im Shop. Leer = Titel der Variation.</p>
            </div>
            <template x-for="opt in variation.options" :key="opt.id">
              <div>
                <label class="rc-opt">
                  <input class="uk-checkbox" type="checkbox" :checked="isOn(item, variation.id, opt.id)" @change="onToggle(item, variation.id, opt.id, \$event.target.checked)">
                  <span class="rc-opt-name" x-text="opt.title"></span>
                  <span class="rc-opt-price" x-text="opt.price ? '+ ' + opt.price : ''"></span>
                </label>
                <template x-if="isOn(item, variation.id, opt.id)">
                  <div class="rc-extra">
                    <div class="rc-extra-grid">
                      <label class="rc-field">
                        <span>Aufpreis (netto)</span>
                        <input class="uk-input uk-form-small" type="text" inputmode="decimal" placeholder="0,00" x-model="item.options[variation.id][opt.id].price">
                      </label>
                      <label class="rc-field">
                        <span>Bezeichnung</span>
                        <input class="uk-input uk-form-small" type="text" x-model="item.options[variation.id][opt.id].label">
                      </label>
                    </div>
                    <template x-if="images.length">
                      <div>
                        <div class="rc-label">Bild</div>
                        <div class="rc-thumbs">
                          <template x-for="img in images" :key="img.n">
                            <button type="button" class="rc-thumb" :class="Number(item.options[variation.id][opt.id].image) === img.n && 'is-on'" :title="Number(item.options[variation.id][opt.id].image) === img.n ? 'Bild abwählen' : 'Bild wählen'" @click="setImage(item, variation.id, opt.id, img.n)">
                              <img :src="img.url" alt="">
                            </button>
                          </template>
                        </div>
                      </div>
                    </template>
                  </div>
                </template>
              </div>
            </template>
          </div>
        </template>
      </div>
    </div>
  </template>

  <button type="button" class="rc-add" @click="add()">
    <svg width="12" height="12" viewBox="0 0 12 12" aria-hidden="true"><path d="M6 1v10M1 6h10" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
    Komponente hinzufügen
  </button>
</div>
$assets
HTML;
  }

  public function ___processInput(WireInputData $input)
  {
    $name = $this->attr('name');
    if (!$input->offsetExists($name)) return $this;
    $posted = (string)$input->get($name);
    if ($posted !== '' && !is_array(json_decode($posted, true))) return $this;
    $json = BundleEditor::encode(BundleEditor::decode($posted));
    if ($json !== (string)$this->value) {
      $this->value = $json;
      $this->trackChange('value');
    }
    return $this;
  }
}
