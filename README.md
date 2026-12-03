# MyParcel for Shopware

[![Latest stable release](https://img.shields.io/github/v/release/myparcelnl/shopware?labelColor=white&label=Latest%20release)](https://github.com/myparcelnl/shopware/releases/latest)

Create MyParcel shipments and labels from your Shopware orders, and show the
MyParcel delivery options in your checkout. For Shopware 6.7 and up.

> **Status: under construction.** This plug-in is being built as part of epic
> [INT-1748](https://myparcelnl.atlassian.net/browse/INT-1748). It is not
> released and not ready for use in a shop.
>
> For Shopware 6.5 and 6.6, use [myparcelnl/shopware6](https://github.com/myparcelnl/shopware6),
> which stays available and receives security fixes.

## Requirements

|          |                 |
| -------- | --------------- |
| Shopware | 6.7.12 or newer |
| PHP      | 8.2 – 8.5       |

## Installation

1. Download `MyParcelShopware-<version>.zip` from the
   [latest release](https://github.com/myparcelnl/shopware/releases/latest).
   Do not use the "Source code" zip: it has no built files and no dependencies.
2. In the admin, go to Extensions → My extensions and click "Upload extension".
   Select the zip.
3. Click "Install" next to MyParcel, and then activate it.

To install from the console instead, extract the zip into `custom/plugins`, so
that you get `custom/plugins/MyParcelShopware`. Then run, from the shop root:

```shell
bin/console plugin:refresh
bin/console plugin:install --activate MyParcelShopware
bin/console cache:clear
```

To update, upload the zip of the new release in the same way, and click
"Update".

Do you use the old plug-in, for Shopware 6.5 and 6.6? Read
[Moving from the old plug-in](docs/moving-from-the-old-plugin.md) first.

## Connecting a MyParcel account

Open Settings → Extensions → MyParcel in the admin, or "Open extension" in the
context menu of the plug-in in the extension list. Enter your API key there. You
find the key in your MyParcel account.

A user needs the "Use MyParcel" permission (Settings → Users & permissions →
Roles → Detailed privileges). An admin user has it.

You can also set the key from the console. The plug-in checks the key when it
saves it:

```shell
read -rs MYPARCEL_API_KEY && export MYPARCEL_API_KEY
bin/console myparcel:account:update
unset MYPARCEL_API_KEY
bin/console myparcel:account:show
```

`read -rs` keeps the key off the command line and out of the shell history.
`myparcel:account:show` never prints the key. A Belgian account uses
SendMyParcel automatically.

The settings and the account apply to the whole installation, for all sales
channels.

## Product settings

The "MyParcel" tab of the product page shows the MyParcel settings of a product,
such as the package type and the country of origin. Each variant has its own
settings. The changes save with the "Save" button of the product.

## Checkout

The delivery options show on the checkout confirm page, below the shipping
methods. The consumer sees them when:

- "Enable delivery options" in the checkout settings is on. It is on until you
  turn it off;
- the cart has products to deliver, and no product has the delivery options
  turned off;
- you linked a package type to the chosen shipping method, in "Allowed shipping
  methods" of the checkout settings.

The plug-in creates no shipping methods. Use your own, and link them in the
checkout settings.

Each fee of the chosen delivery options is a separate line in the cart, with the
tax rules of the shipping costs. The pickup discount never makes the shipping
costs negative, also not after a free-shipping promotion.

The "Custom CSS" of the checkout settings applies to the delivery options.

For a pickup point, the shipping address of the order stays the address of the
consumer. The pickup point is in the MyParcel data of the order.

### Custom themes

The checkout script finds the line items, the totals, the order form, the
order hash and the order button by the class names and ids of the default
Storefront theme. A theme that changes them sets its own in Twig, without a new
build of the script. Give only the selectors that differ:

```twig
{% sw_extends '@MyParcelShopware/storefront/page/checkout/confirm/confirm-shipping.html.twig' %}

{% block myparcel_checkout_delivery_options %}
    {% set myparcelSelectors = {summary: '.my-theme-summary', submit: '#my-theme-order-button'} %}
    {{ parent() }}
{% endblock %}
```

The keys are `products`, `summary`, `form`, `hash` (inside the form) and
`submit`.

## Tracking codes

When a shipment gets a barcode, the plug-in adds it to the tracking codes of the
order delivery. That is the delivery that the shipping address comes from.
Shopware shows these codes in the admin and in the customer account, with the
tracking URL of the shipping method. The plug-in removes the barcode of a deleted
shipment and keeps the codes that you entered. A return shipment adds no code.

The default mail templates of Shopware do not show tracking codes. To show them
in a mail, add this to the template:

```twig
{% for delivery in order.deliveries %}
    {% for trackingCode in delivery.trackingCodes %}
        {{ trackingCode }}
    {% endfor %}
{% endfor %}
```

## Support

Contact [MyParcel support](https://www.myparcel.nl/services/contact/). Send the
log of the plug-in with your question: `var/log/myparcel_prod-<date>.log` in the
shop root.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) for the development environment, the
checks, the releases and how the plug-in works inside.
