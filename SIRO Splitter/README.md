[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FSIRO%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/modul-siro-rollos-mit-connector-si7002/133580)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FSIRO%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/v81-v90-q1-2026/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#10-lizenz)
[![Check Style](https://github.com/Nall-chan/SIRO/workflows/Check%20Style/badge.svg)](https://github.com/Nall-chan/SIRO/actions)
[![Run Tests](https://github.com/Nall-chan/SIRO/workflows/Run%20Tests/badge.svg)](https://github.com/Nall-chan/SIRO/actions)  
[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](#2-spenden)
[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](#2-spenden)  

# SIRO Splitter <!-- omit in toc -->

Verbindet Symcon über eine RS485-Schnittstelle mit der SIRO Connector Bridge und verteilt die Daten an die Rollos.

## Inhaltsverzeichnis <!-- omit in toc -->

- [1. Funktionsumfang](#1-funktionsumfang)
- [2. Voraussetzungen](#2-voraussetzungen)
- [3. Software-Installation](#3-software-installation)
- [4. Einrichten der Instanzen in IP-Symcon](#4-einrichten-der-instanzen-in-ip-symcon)
- [5. Statusvariablen](#5-statusvariablen)
- [6. Visualisierung](#6-visualisierung)
  - [Kachel Visualisierung](#kachel-visualisierung)
  - [WebFront Visualisierung](#webfront-visualisierung)
- [7. PHP-Befehlsreferenz](#7-php-befehlsreferenz)
- [8. Aktionen](#8-aktionen)
- [9. Anhang](#9-anhang)
  - [1. Changelog](#1-changelog)
  - [2. Spenden](#2-spenden)
- [10. Lizenz](#10-lizenz)

## 1. Funktionsumfang

- Sucht die Bridge, liest deren Adresse und Firmware und schaltet die Statusmeldungen der Motoren ein.
- Sendet die Befehle aller Rollos nacheinander mit einer Pause, damit sich auf dem Bus nichts überschneidet.
- Liest nach dem Verbinden die Position aller Motoren.
- Überwacht die Verbindung zur Bridge und meldet einen Ausfall als Fehlerstatus.
- Startet die Bridge auf Wunsch neu.

## 2. Voraussetzungen

- Symcon ab Version 9.0
- SIRO Connector Bridge mit RS485-Schnittstelle und Firmware ab 0.6.6
- RS485-Schnittstelle an Symcon: USB- bzw. serieller Adapter oder ein LAN/RS485-Wandler

## 3. Software-Installation

Dieses Modul ist Bestandteil der [SIRO Smart Rollos Library](../README.md#3-software-installation).

## 4. Einrichten der Instanzen in IP-Symcon

Der Splitter wird beim Anlegen des [SIRO Konfigurators](../SIRO%20Configurator/README.md) automatisch mit erstellt. Unter `Instanz hinzufügen` ist er unter dem Hersteller `SIRO` oder über den Schnellfilter zu finden.

![Instanz hinzufügen](../imgs/create.png)

Als übergeordnete Instanz legt Symcon einen seriellen Port an. Der Splitter stellt dort 9600 Baud, 8 Datenbits, 1 Stoppbit und keine Parität ein; nur der Anschluss ist noch auszuwählen.

Bei einem LAN/RS485-Wandler wird der serielle Port in der Konsole gegen einen Client Socket getauscht. Die Schnittstellenparameter sind dann am Wandler selbst einzustellen.

![Konfiguration](imgs/config.png)

Alle Eigenschaften stehen unter `Experteneinstellungen`:

| Eigenschaft                      | Name              | Typ     | Standardwert | Beschreibung                                                                                                   |
| -------------------------------- | ----------------- | ------- | :----------: | -------------------------------------------------------------------------------------------------------------- |
| Adresse der Bridge (000 = suchen) | BridgeAddress     | string  |     000      | Drei Ziffern. Bei `000` wird die Bridge gesucht. Bei mehreren Bridges an einem Bus hier die Adresse eintragen. |
| Pause zwischen zwei Befehlen     | SendInterval      | integer |     100      | Pause in Millisekunden, 0 bis 5000. Der Hersteller empfiehlt mehr als 100 ms.                                   |
| Verbindung prüfen alle (0 = nie) | KeepAliveInterval | integer |     300      | Abstand in Sekunden, 0 bis 86400. Bei `0` wird die Verbindung nicht geprüft.                                    |

```php
IPS_SetProperty(12345, 'SendInterval', 200);
IPS_ApplyChanges(12345);
```

Die Schaltfläche `Bridge neu starten` entspricht der Funktion `SIRO_RebootBridge`.

**Status der Instanz**

| Status | Bedeutung                                                                    |
| :----: | ---------------------------------------------------------------------------- |
|  102   | Verbunden                                                                    |
|  104   | Schnittstelle geschlossen                                                    |
|  201   | Bridge nicht gefunden: Beim Verbinden kam keine Antwort.                     |
|  202   | Verbindung verloren: Die Bridge antwortet im Betrieb nicht mehr.             |

Bei einem Fehlerstatus versucht Symcon selbstständig, die Verbindung wiederherzustellen.

> [!NOTE]
> Bei mehreren Bridges an einem Bus antworten alle gleichzeitig auf die Suche. Jeder Splitter benötigt dann die Adresse seiner Bridge. Die Adressen der Bridges lassen sich nur einzeln ermitteln, also mit jeweils nur einer angeschlossenen Bridge.

## 5. Statusvariablen

| Name     | Ident    | Typ    | Bedienbar | Beschreibung                    |
| -------- | -------- | ------ | :-------: | ------------------------------- |
| Firmware | FIRMWARE | string |   nein    | Firmware der Bridge, z. B. 0.6.6 |

Die Zusammenfassung der Instanz zeigt die Adresse der Bridge.

## 6. Visualisierung

### Kachel Visualisierung

![Kachel Visualisierung](imgs/tile_list.png)

### WebFront Visualisierung

Das klassische WebFront zeigt das Symbol der Variable nicht an.

## 7. PHP-Befehlsreferenz

```php
bool SIRO_RebootBridge(integer $InstanzID);
```

Startet die Bridge neu. Liefert `true`, wenn die Bridge den Neustart bestätigt hat, sonst `false` mit einer Fehlermeldung. Etwa 15 Sekunden später prüft der Splitter die Verbindung und schaltet die Statusmeldungen der Motoren wieder ein. Bis dahin kommen keine Positionsmeldungen an.

```php
SIRO_RebootBridge(12345);
```

## 8. Aktionen

**Grundsätzlich können alle bedienbaren Statusvariablen als Ziel einer [`Aktion`](https://www.symcon.de/service/dokumentation/konzepte/automationen/ablaufplaene/aktionen/) mit `Auf Wert schalten` angesteuert werden, so dass hier keine speziellen Aktionen benutzt werden müssen.**

## 9. Anhang

### 1. Changelog

[Changelog der Library](../README.md#2-changelog)

### 2. Spenden

Schenkungen als Unterstützung für den Autor werden hier akzeptiert:

[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](https://paypal.me/Nall4chan)

[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](https://www.amazon.de/hz/wishlist/ls/YU4AI9AQT9F?ref_=wl_share)

## 10. Lizenz

[Custom NC-SA](../LICENSE)
