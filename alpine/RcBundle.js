/**
 * Bundle Component
 *
 * Adds a bundle combination directly to the cart (no product page needed).
 * Use $bundle->rcAttributes($variation) on the wrapping element:
 *
 * <div {$bundle->rcAttributes($combo['variation'])|noescape}>
 *   <input type="number" x-model.number="amount">
 *   <button @click.prevent="addToCart()">Add to cart</button>
 * </div>
 *
 * Show prices for the current amount: <span x-text="total(1234.5)">
 *
 * To switch combinations (eg radio buttons on the product page) set the
 * variation property: @click="variation = '6807:6810-6819:6822'"
 */
RockCommerce.addComponent("RcBundle", {
  amount: 1,
  minamount: 1,
  maxamount: 10,
  pid: 0,
  variation: "",

  ready() {
    this.pid = parseInt(this.$rcattr("rc-pid"));
    this.variation = this.$rcattr("rc-variation") || "";
    this.minamount = parseInt(this.$rcattr("rc-minamount") || 1);
    this.maxamount = parseInt(this.$rcattr("rc-maxamount") || 10);
    // keep an amount the user may have entered before ready() was called
    this.normalizeAmount();
    this.$watch("amount", () => this.normalizeAmount());
  },

  /**
   * Hookable add to cart method
   */
  ___addToCart() {
    this.normalizeAmount();
    RockCommerce.cart.addItem({
      pid: this.pid,
      amount: this.amount,
      variation: this.variation,
      taxID: RockCommerce.taxrates.currentID,
    });
  },

  minus() {
    this.amount = Math.max(this.minamount, (parseInt(this.amount) || 0) - 1);
  },

  normalizeAmount() {
    let amount = parseInt(this.amount);
    if (isNaN(amount)) return;
    amount = Math.min(this.maxamount, Math.max(this.minamount, amount));
    if (amount !== this.amount) this.amount = amount;
  },

  /**
   * Format price * amount, eg x-text="total(1234.5)"
   */
  total(price) {
    return new RockMoney(price).times(parseInt(this.amount) || 1).format();
  },

  plus() {
    this.amount = Math.min(this.maxamount, (parseInt(this.amount) || 0) + 1);
  },
});
