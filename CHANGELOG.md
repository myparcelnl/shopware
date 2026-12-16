# Changelog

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
