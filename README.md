# Cockpit Agent

Lichtgewicht package dat de gezondheid van een PHP-app beveiligd doorgeeft aan de Cockpit. De Cockpit haalt de gegevens zelf op, dus er is geen cronjob op de klantserver nodig.

- Geen afhankelijkheden, PHP 8.1+
- Laravel: werkt meteen na installatie
- Symfony (en Shopware): één bundle en één route-import
- Andere PHP-projecten met Composer: één klein bestand

## Wat het doorgeeft

| Meting | |
|---|---|
| PHP-versie, OPcache, `display_errors`, geheugenlimiet | |
| Framework, versie, omgeving, **debugmodus**, onderhoudsmodus | |
| Geïnstalleerde Composer-pakketten (zonder dev) | voor de lekken- en updatecheck in de Cockpit |
| Welke pakketten direct in `composer.json` staan, en de bron van eigen pakketten (VCS, path, private registry) | inloggegevens, tokens en lokale paden worden uit de URL gehaald |
| Vrije schijfruimte | |
| Aantal fouten in het log, laatste 24 uur | alleen het einde van grote logs wordt gelezen |
| Laatste back-up (tijd en grootte) | spatie/laravel-backup wordt automatisch herkend |
| Laravel: mislukte jobs, of de scheduler draait | |

Er gaat **nooit** code, `.env`-inhoud, wachtwoorden of klantdata mee.

## Beveiliging

Het endpoint is ontworpen om ook te overleven als iemand het verkeer kan zien of het pad kent.

- **Ondertekende verzoeken.** HMAC-SHA256 over protocolversie, methode, host, pad, tijdstempel, nonce en de hash van de body. Een handtekening voor de ene site of het ene pad werkt nergens anders.
- **Geen replay.** Een verzoek is max. 5 minuten geldig en elke nonce werkt precies één keer. De nonce wordt pas geclaimd nadat de handtekening klopt, dus vreemden kunnen de opslag niet volspammen.
- **Ondertekend antwoord.** Ook het antwoord draagt een handtekening, gekoppeld aan de nonce van het verzoek. Een vals "alles in orde" van iemand ertussen (of een gekaapte DNS) wordt door de Cockpit herkend en als kritiek gemeld.
- **Onzichtbaar.** Bij elke fout (geen geheim, geheim korter dan 32 tekens, verkeerde methode, verkeerd IP, ongeldige handtekening, hergebruikte nonce) antwoordt het endpoint met een gewone **404**.
- **Optionele IP-allowlist.** `COCKPIT_AGENT_ALLOWED_IPS=203.0.113.7` laat alleen de Cockpit binnen.
- **Alleen-lezen.** Het endpoint voert niets uit en accepteert geen invoer. Er gaat nooit code, `.env`-inhoud, wachtwoorden of klantdata mee.
- Laravel: het endpoint draait zonder sessie, cookies of CSRF. Een meting die faalt komt als `null` in het rapport en breekt nooit de site.

De nonces staan in een map met rechten `0700`: `storage/framework/cockpit-agent-nonces` (Laravel) of `var/cockpit-agent-nonces` (Symfony en standalone). Die map moet schrijfbaar zijn voor PHP; lukt dat niet, dan weigert het endpoint alles (fail closed).

## Installatie

```bash
composer require ohastudios/cockpit-agent
```

Zet in `.env` het geheim dat je bij de site in de Cockpit vindt:

```
COCKPIT_AGENT_SECRET=...
# optioneel
COCKPIT_AGENT_ALLOWED_IPS=
```

Behandel het geheim als een wachtwoord: niet in git, niet via mail. Vermoed je een lek, klik dan in de Cockpit op "Geheim vervangen".

### Laravel

Verder niets. De route `/.well-known/cockpit` wordt automatisch geregistreerd.

Optioneel: `php artisan vendor:publish --tag=cockpit-agent` voor de config (logpaden, back-uplocatie, heartbeat uitzetten).

Gebruikt de site de scheduler (`schedule:run` in cron), dan voegt het package een heartbeat toe die elke minuut een leeg bestandje aanraakt. Zo ziet de Cockpit wanneer de scheduler stilvalt.

### Symfony en Shopware

```php
// config/bundles.php
Oha\CockpitAgent\Symfony\CockpitAgentBundle::class => ['all' => true],
```

```yaml
# config/routes/cockpit_agent.yaml
cockpit_agent:
    resource: '@CockpitAgentBundle/Resources/config/routes.php'
```

Gebruik je een firewall met `access_control` op `^/`, zet het endpoint dan open (de handtekening is de beveiliging):

```yaml
- { path: ^/\.well-known/cockpit, roles: PUBLIC_ACCESS }
```

Optioneel: `COCKPIT_AGENT_BACKUP_GLOB=/pad/naar/backups/*.tar.gz`

### PHP zonder framework (wel met Composer)

`public/.well-known/cockpit/index.php`:

```php
<?php
require __DIR__.'/../../../vendor/autoload.php';

Oha\CockpitAgent\Endpoint::serve(dirname(__DIR__, 3), getenv('COCKPIT_AGENT_SECRET'), [
    'log_paths' => [dirname(__DIR__, 3).'/logs/*.log'],
]);
```

## Webserver

`/.well-known/` wordt soms door de webserver zelf afgehandeld, voor Let's Encrypt. Bij de standaardconfiguratie van Laravel en Symfony (Apache `.htaccess` of nginx met `try_files ... /index.php`) komt `/.well-known/cockpit` gewoon bij de app terecht. Geeft de Cockpit "Agent antwoordt niet", controleer dan of de webserver dit pad niet blokkeert. In Laravel kun je het pad ook aanpassen met `COCKPIT_AGENT_PATH`.

## Ontwikkelen

```bash
composer install
vendor/bin/phpunit
```
