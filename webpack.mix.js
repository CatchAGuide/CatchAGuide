const crypto = require("crypto");
const mix = require("laravel-mix");

/*
 |--------------------------------------------------------------------------
 | Mix Asset Management
 |--------------------------------------------------------------------------
 |
 | Mix provides a clean, fluent API for defining some Webpack build steps
 | for your Laravel applications. By default, we are compiling the CSS
 | file for the application as well as bundling up all the JS files.
 |
 */

// Node/OpenSSL 3 rejects md4. loader-utils then falls back to a WASM hasher,
// which OOMs on memory-limited shared hosts (SiteGround) when hashing
// Leaflet PNGs and other assets via file-loader.
const origCreateHash = crypto.createHash;
crypto.createHash = (algorithm, options) =>
  origCreateHash(algorithm === "md4" ? "sha256" : algorithm, options);

mix.webpackConfig({
  stats: {
    children: true,
  },
  output: {
    hashFunction: "sha256",
  },
  // Lower peak memory during production builds on shared hosting.
  parallelism: 1,
});

mix.sass("resources/sass/app.scss", "public/css/app.css");
mix.sass("resources/sass/guide-area/guide-area.scss", "public/css/guide-area.css");
mix.sass("resources/sass/admin/_offer-sendout.scss", "public/css/admin-offer-sendout.css");
mix.sass("resources/sass/admin/_sales-builder.scss", "public/css/admin-sales-builder.css");
mix.sass("resources/sass/admin/auth.scss", "public/css/admin-auth.css");
mix.sass("resources/sass/admin/layout.scss", "public/css/admin-layout.css");
mix.sass("resources/sass/admin/_category-pages.scss", "public/css/admin-category-pages.css");
mix.sass("resources/sass/backoffice/backoffice.scss", "public/css/backoffice.css");
// creates 'dist/app.css'

mix.js("resources/js/app.js", "public/js/app.js");
mix.js("resources/js/maps/index.js", "public/js/maps.js");
mix.js("resources/js/maps/places-entry.js", "public/js/places.js");
mix.js("resources/js/checkout/tour-checkout.js", "public/js/tour-checkout.js");
mix.js("resources/js/checkout/booking-reject.js", "public/js/booking-reject.js");
mix.js("resources/js/checkout/camp-checkout.js", "public/js/camp-checkout.js");
mix.js("resources/js/checkout/trip-checkout.js", "public/js/trip-checkout.js");
mix.js("resources/js/checkout/voucher-checkout.js", "public/js/voucher-checkout.js");
mix.js("resources/js/vouchers/voucher-landing.js", "public/js/voucher-landing.js");
mix.sass("resources/sass/maps.scss", "public/css/maps.css");

mix.version();

// Admin WYSIWYG (Jodit, MIT): self-hosted copy of the npm build, loaded by admin.layouts.includes.*.
mix.copy("node_modules/jodit/es2021/jodit.fat.min.js", "public/vendor/jodit/jodit.fat.min.js");
mix.copy("node_modules/jodit/es2021/jodit.fat.min.css", "public/vendor/jodit/jodit.fat.min.css");
