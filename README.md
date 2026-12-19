<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="resources/static/img/logo-horizontal-white.png">
    <img src="resources/static/img/logo-full.svg" alt="Saldar" width="232">
  </picture>
</p>

<p align="center">
  Saldar is an open-source invoicing fork of InvoiceShelf.
</p>

<p align="center">
  <a href="https://invoiceshelf.com/download"><strong>Upstream downloads</strong></a>
  ·
  <a href="https://demo.invoiceshelf.com/"><strong>Try the live demo</strong></a>
  ·
  <a href="https://docs.invoiceshelf.com/">Documentation</a>
  ·
  <a href="https://discord.gg/eHXf4zWhsR">Join Discord</a>
</p>

<p align="center">
  <b>Upstream project</b><br>
  <a href="https://github.com/InvoiceShelf/InvoiceShelf/releases"><img src="https://img.shields.io/github/v/release/InvoiceShelf/InvoiceShelf" alt="Latest stable InvoiceShelf release"></a>
  <a href="https://github.com/InvoiceShelf/InvoiceShelf/stargazers"><img src="https://img.shields.io/github/stars/InvoiceShelf/InvoiceShelf" alt="InvoiceShelf GitHub stars"></a>
  <a href="https://github.com/InvoiceShelf/InvoiceShelf/issues"><img src="https://img.shields.io/github/issues/InvoiceShelf/InvoiceShelf" alt="Open InvoiceShelf issues"></a>
  <a href="https://github.com/InvoiceShelf/InvoiceShelf/blob/3.x/LICENSE"><img src="https://img.shields.io/github/license/InvoiceShelf/InvoiceShelf" alt="InvoiceShelf license"></a>
  <a href="https://github.com/InvoiceShelf/InvoiceShelf/commits/3.x/"><img src="https://img.shields.io/github/last-commit/InvoiceShelf/InvoiceShelf/3.x" alt="Latest commit on InvoiceShelf 3.x"></a>
</p>

> [!WARNING]
> The default `3.x` branch is an alpha preview. It is ready for testing and
> feedback, but not for production data. Use the supported
> [`2.x` release](https://github.com/InvoiceShelf/InvoiceShelf/tree/2.x) for a
> production installation.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset=".github/assets/dashboard-dark.webp">
  <img alt="The InvoiceShelf dashboard: what customers owe, split into overdue and due soon, and a year of sales, receipts and expenses" src=".github/assets/dashboard-light.webp">
</picture>

## Run your invoicing from one place

InvoiceShelf is a self-hosted web application for creating invoices, tracking
payments and expenses, and keeping customer accounts organised. It is built for
freelancers and small businesses that want a focused workflow without giving up
control of their data.

Want to look around before installing? The [public demo](https://demo.invoiceshelf.com/)
includes sample data and resets automatically.

- Create invoices and estimates, then export polished PDFs.
- Record payments and see what each customer still owes.
- Track expenses, taxes, and business reports.
- Schedule recurring invoices for repeat work.
- Give customers a portal for invoices, estimates, and payment history.
- Companies with a Services catalog get a shorter form when adding or editing customers. Existing customer details are retained. Each company owner can upload the company’s Yape QR by dropping an image onto the upload area or browsing for the file next to the logo preview in Company information. Invoice PDFs include the billing recipient’s name and any available phone or email, including when there is no billing address. The assigned Owner role can manage Company information and Preferences within its company. Instance administrators can configure which company settings links appear for each role preset under Administration → Settings → Role Presets. The Owner preset starts with all permissions. Instance administrators can edit its permissions for all companies from the same screen. Ownership-only actions remain tied to the company owner. Set the service name and upload the shared sign-in, loading screen, sidebar and browser tab logo under Administration → Global Settings → Appearance. Upload separate light and dark logos for sign-in and loading. The expanded sidebar uses the dark logo in both themes. Upload a compact icon for the collapsed sidebar. The default logo also supplies the favicon and installed web app icons. Set a background color for those icons in Appearance. The installed web app uses the service name. If your browser retains an older name or icon, reinstall the web app. Use the chevrons at the top of the desktop sidebar to switch between icons and the full menu.
- Manage multiple companies and invite team members with scoped roles.
- Issue EN 16931 e-invoices: ZUGFeRD / Factur-X PDFs with the e-invoice XML
  embedded (3.x, with the official E-Invoicing module).

The company dashboard opens on the current calendar month. Its period selector
also offers today, this week, previous month, fiscal years, and custom dates.
The selected period drives collected payments and net cash flow. The receivable
and payable cards show current balances independently of the period.

Platform administrators can create and delete companies in **Administration →
Companies**. Deletion requires entering the company's exact name. Company owners
can set the catalog to Products or Services and upload a separate Yape QR
under **Settings → Company Info**. Payment Gateway Manager 1.1.4 or later uses
the QR of the company that issued the invoice. The checkout remains a simulation.

Self-hosted installations of the Payment Gateway Manager module can update it
from **Administration → Modules → Payment Gateway Manager**. When its GitHub
repository publishes a newer stable release with the `PaymentGatewayManager.zip`
asset, select **Update to** to install it on the server. The server must have
outbound HTTPS access to GitHub and write access to `Modules/`.

For the Payment Gateway Manager email pilot, set
`YAPE_EMAIL_PILOT_COMPANY_ID` to the internal ID of the company. Enable the
module receiver. An eligible PEN invoice sent to the customer's email or
to the controlled mailbox set in `YAPE_EMAIL_PILOT_TEST_RECIPIENT` includes
the Yape button and PDF attachment. The preview shows the same layout
without issuing a payment link. With module 1.1.6 or later, resending after
a balance change issues a new link and invalidates the old one. Use a mailbox
you control for delivery tests. The checkout remains a simulation.

Module 1.0.14 supplies the Yape logo for the email button and checkout.

Optional official modules can add specialised features without making the core
application heavier.

### E-invoicing

InvoiceShelf 3.x issues e-invoices to the European standard EN 16931 through
the official [E-Invoicing module](https://github.com/InvoiceShelf/module-e-invoicing):

- An invoice's PDF becomes a **ZUGFeRD / Factur-X** hybrid e-invoice, a
  PDF/A-3 file with the EN 16931 XML inside that accounting software reads.
  This meets the German B2B e-invoicing rules and is one of the formats the
  French reform accepts.
- The XML can also be downloaded on its own, for portals that take a file.
- Each invoice shows whether it qualifies and, if not, exactly what is missing.
- Tax types carry their EN 16931 tax category and units their UN/ECE unit code.

It needs the Gotenberg PDF driver. UBL formats (Peppol BIS Billing, XRechnung
UBL) and sending through Peppol are planned.

## Install InvoiceShelf

### Production: InvoiceShelf 2.x

Install the current stable release from the
[self-hosted download page](https://invoiceshelf.com/download), or run the
official Docker image with the `:latest` tag. Follow the
[installation guide](https://docs.invoiceshelf.com/installation.html) for the
complete setup and upgrade instructions.

### Preview: InvoiceShelf 3.x

Use the preview only with disposable or backed-up data:

- Download the latest 3.x preview from the
  [self-hosted download page](https://invoiceshelf.com/download).
- For Docker, use `invoiceshelf/invoiceshelf:next` instead of `:latest` in the
  [official Compose setup](https://github.com/InvoiceShelf/docker).

A minimal SQLite Docker setup looks like this:

```bash
git clone https://github.com/InvoiceShelf/docker.git invoiceshelf
cd invoiceshelf
cp docker-compose.sqlite.yml docker-compose.yml
# For the 3.x preview, change the image tag in docker-compose.yml to :next.
docker compose up -d
```

Open <http://localhost:8090> and finish the setup wizard. Read the
[Docker guide](https://docs.invoiceshelf.com/install/docker.html) before using
InvoiceShelf on a public server.

For a traditional web-server installation, see the
[manual installation guide](https://docs.invoiceshelf.com/install/manual.html).
InvoiceShelf 3.x requires PHP 8.4 or 8.5 and supports MySQL/MariaDB,
PostgreSQL, and SQLite. Docker includes the required application runtime.
For an existing SQLite installation, see [Copying SQLite to PostgreSQL](docs/features/sqlite-to-postgresql.md).

## Learn and get help

- [User and installation documentation](https://docs.invoiceshelf.com/)
- [API reference](https://api-docs.invoiceshelf.com/)
- [Discord community](https://discord.gg/eHXf4zWhsR)
- [Bug reports and feature requests](https://github.com/InvoiceShelf/InvoiceShelf/issues)

## Contribute

Code contributions are welcome. Start with the
[contribution guide](CONTRIBUTING.md) and use the development environment in
[`docker/development`](docker/development/README.md).

You can also help translate InvoiceShelf on
[Crowdin](https://crowdin.com/project/invoiceshelf).

## License

InvoiceShelf is released under the
[GNU Affero General Public License v3.0](LICENSE).

### Daily cash-flow dashboard

The **Today** preset groups documents by their recorded hour in the browser's
time zone. Each document still belongs to its accounting date. Entries recorded
on a different day, or without a creation timestamp, appear under **No recorded
hour** so the chart and daily totals still reconcile.

When an online payment fully settles one invoice, staff who subscribe to both
notices receive **Invoice paid** on their shared channels. The payment notice
still goes to recipients and channels that only receive payment updates.

### Customer checkout and automatic receipts

With a compatible payment gateway connected, invoice emails can link to the
customer's invoice page and attach its PDF. The pay button starts checkout
from that page after the customer chooses to pay.

To enable automatic customer receipts for confirmed gateway payments, set
`GATEWAY_RECEIPT_COMPANY_IDS` to a comma-separated list of company IDs. The
setting is empty by default. The receipt uses the company's payment email and
PDF attachment settings. For sandbox validation, use an isolated capture
transport and a company configured to use that transport.
