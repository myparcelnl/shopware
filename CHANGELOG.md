# Changelog

## [1.0.0](https://github.com/myparcelnl/shopware/compare/v0.1.0...v1.0.0) (2026-12-16)


### ⚠ BREAKING CHANGES

* the plugin's technical name changed, so an existing install has to be uninstalled under the old name before installing the new one.

### ✨ New Features

* add the MyParcel settings page to the Shopware admin ([#15](https://github.com/myparcelnl/shopware/issues/15)) ([23d6b02](https://github.com/myparcelnl/shopware/commit/23d6b02ed166834bf09e660245b853a12c3e3d40))
* dev-loop with automatic scoping and a CI baseline ([#3](https://github.com/myparcelnl/shopware/issues/3)) ([810c671](https://github.com/myparcelnl/shopware/commit/810c671804805f0c8d7ce682d5f60d9a7f0f3bd7))
* give the MyParcel screens the look of the Shopware admin ([#29](https://github.com/myparcelnl/shopware/issues/29)) ([fd15f3e](https://github.com/myparcelnl/shopware/commit/fd15f3e911d917032815af4a440cb8ff1f23caf7))
* keep the MyParcel settings through a plug-in update ([#43](https://github.com/myparcelnl/shopware/issues/43)) ([72453c2](https://github.com/myparcelnl/shopware/commit/72453c242fa51ae7ebc81d9b42c1e12fa6e80c5c))
* **order:** export orders automatically and add the barcodes to the tracking codes ([#27](https://github.com/myparcelnl/shopware/issues/27)) ([a400699](https://github.com/myparcelnl/shopware/commit/a40069953f283e5aa4ff1468e5d64e7e3484c8b0))
* PDK base contracts for settings, account, HTTP client and language ([#5](https://github.com/myparcelnl/shopware/issues/5)) ([37e6d84](https://github.com/myparcelnl/shopware/commit/37e6d847efa63ab889e54a0228cfed740d6ee2f5))
* plugin skeleton, vendor scoping and PDK boot ([#1](https://github.com/myparcelnl/shopware/issues/1)) ([f18ec85](https://github.com/myparcelnl/shopware/commit/f18ec8563d25ba21d0e9e56160f95b4d32b91b68))
* **product:** add the external product reference to the product ([cbbe66a](https://github.com/myparcelnl/shopware/commit/cbbe66a0ce033eda17c06fcd4166c8fa262fe47a))
* read Shopware orders and products through the PDK ([#20](https://github.com/myparcelnl/shopware/issues/20)) ([eeca7b6](https://github.com/myparcelnl/shopware/commit/eeca7b60a14aa705deb8b177b0fa5e6e5cd8f8f0))
* route admin, storefront and webhook requests to the PDK ([#9](https://github.com/myparcelnl/shopware/issues/9)) ([ce981de](https://github.com/myparcelnl/shopware/commit/ce981de9eabcda76e1d9c8f0dd96d9053391c034))
* show delivery options in the checkout and charge their fees ([#24](https://github.com/myparcelnl/shopware/issues/24)) ([e1f336d](https://github.com/myparcelnl/shopware/commit/e1f336d3d586b90891d414b1b235cae15601617a))
* show MyParcel in the order list, order detail and product detail ([#22](https://github.com/myparcelnl/shopware/issues/22)) ([4b57f3c](https://github.com/myparcelnl/shopware/commit/4b57f3ccf6da79007c82ed8c4953ab6083e48ebc))


### 🐛 Bug Fixes

* remove the bundled copy of Shopware from the plug-in zip ([#41](https://github.com/myparcelnl/shopware/issues/41)) ([a802a7e](https://github.com/myparcelnl/shopware/commit/a802a7e68c7beadbf4942182e577060f2c83fd30))
