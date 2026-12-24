# Changelog

## [1.1.0](https://github.com/myparcelnl/shopware/compare/v1.0.0...v1.1.0) (2026-12-22)


### ⚠ BREAKING CHANGES

* the plug-in requires PHP 8.3, 8.4 or 8.5. Update PHP before you update the plug-in. Shopware 6.7.12 stays the minimum.

### ✨ New Features

* **admin:** show the chosen pickup location of an order ([#45](https://github.com/myparcelnl/shopware/issues/45)) ([591242d](https://github.com/myparcelnl/shopware/commit/591242d3e7c24324c3dcfdd3a72d763a86b25182))
* require PHP 8.3 or higher ([f82e474](https://github.com/myparcelnl/shopware/commit/f82e474e3cc3aa874a6539916d30965d5bb924a8))


### 🐛 Bug Fixes

* **admin:** fix the missing €100 option in the insurance amounts ([591242d](https://github.com/myparcelnl/shopware/commit/591242d3e7c24324c3dcfdd3a72d763a86b25182))

## 1.0.0 (2026-12-16)

This is the first release of the MyParcel plug-in for Shopware 6.7. The plug-in is built on our Plugin Development Kit (PDK). The PDK is the shared codebase of all our e-commerce plug-ins, so fixes and new features reach Shopware at the same time as the other platforms.

### ✨ Features

* Configure your MyParcel account, carriers and shipment defaults on a settings page in the Shopware admin.
* Show delivery options in the checkout and charge their fees.
* See and manage MyParcel shipments in the order list and the order detail.
* Export orders automatically and add the barcodes to the tracking codes.
* Set MyParcel settings per product, including the external product reference.

### Requirements

* Shopware 6.7.12 or a newer 6.7 version
* PHP 8.2 to 8.5

### Moving from the old plug-in

Do you use the old MyParcel plug-in for Shopware 6.5 and 6.6 (`MyPaShopware`)? It does not work with Shopware 6.7. Uninstall it before you install this plug-in. This plug-in does not take over the API key, the settings or the product settings of the old plug-in.
