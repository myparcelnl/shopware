# Moving from the old plug-in

The old MyParcel plug-in, [myparcelnl/shopware6](https://github.com/myparcelnl/shopware6),
works with Shopware 6.5 and 6.6. It does not work with Shopware 6.7. This
plug-in works with Shopware 6.7.12 and newer 6.7 versions. It is a new
plug-in, not an update of the old one, so you replace the old one and set this
one up again.

## What does not come along

This plug-in does not read the data of the old plug-in. You enter these again:

- the API key;
- the settings;
- the MyParcel settings of your products.

The shipments that you made with the old plug-in stay in your MyParcel account.
This plug-in does not show them on the orders.

## Steps

1. **Before you update Shopware**, write down the settings of the old plug-in.
   Create the shipments of the orders that are still open with the old plug-in.
2. Deactivate the old plug-in (MyParcel, technical name `MyPaShopware`) and
   uninstall it. "Keep user data" keeps its tables and custom fields in the
   database. This plug-in does not use them, so you can remove them when you no
   longer need them.
3. Update Shopware to 6.7.12 or a newer 6.7 version, and PHP to 8.3, 8.4 or
   8.5.
4. Install this plug-in. See [Installation](README.md#installation).
5. Connect your MyParcel account with your API key. See
   [Connecting a MyParcel account](README.md#connecting-a-myparcel-account).
6. Enter your settings again, in Settings → Extensions → MyParcel.
7. Link your shipping methods to a package type, in "Allowed shipping methods"
   of the checkout settings. The old plug-in created a shipping method named
   "MyParcel" (or "SendMyParcel"). The uninstall does not remove it, so you can
   link that one, or use your own.
8. Enter the MyParcel settings of your products again, in the "MyParcel" tab of
   the product page.
9. Do you have a theme or mail template that uses the templates or the data of
   the old plug-in? Remove those parts. For tracking codes in mails, see
   [Tracking codes](README.md#tracking-codes).
10. Place a test order, and create a shipment for it.

## Help

Contact [MyParcel support](https://developer.myparcel.nl/contact.html).
