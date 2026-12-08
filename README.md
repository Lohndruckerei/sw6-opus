# Opus – Steuerung der internen Produktion für Shopware 6

> In Entwicklung – Version 0.3.0 (Runde 32), Änderungen in [CHANGELOG_de-DE.md](CHANGELOG_de-DE.md).

Shopware-6.7-Plugin der Lohndruckerei: Arbeitsstationen (frei erweiterbar), regelbasiertes Routing anhand der Konfiguration aus Mensura, Jobs, Laufzettel mit QR-Code und touchtaugliche Stationsansichten.
Teil der Familie [Ordo](https://github.com/Lohndruckerei/sw6-ordo) (Auftragsworkflow), allein lauffähig.

## Dokumentation
- [Konzept, Datenmodell, Fahrplan, offene Fragen](docs/KONZEPT.md)
- [Schnittstellen](docs/INTEGRATION.md) · [Entwicklung](docs/ENTWICKLUNG.md)

## Installation (Entwicklung)
```bash
~/projekte/sw6-entwicklung-lohndruckerei/docker/sw "bin/console plugin:refresh && bin/console plugin:install --activate LdOpus && bin/console cache:clear"
```
Auszuführen auf der Testumgebung LD-DEV (`ssh claude_ai@10.167.80.175`), wo der gemeinsame Container läuft.
Shopware-Befehle, die Cache oder Build anfassen, laufen dort nur über `docker/sw` (Sperre, siehe `docs/ENTWICKLUNG.md`).
Shop: http://ld-dev.lan · Administration: http://ld-dev.lan/admin
