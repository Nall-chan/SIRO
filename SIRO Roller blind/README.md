[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FSIRO%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/modul-siro-rollos-mit-connector-si7002/133580)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FSIRO%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/v81-v90-q1-2026/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#10-lizenz)
[![Check Style](https://github.com/Nall-chan/SIRO/workflows/Check%20Style/badge.svg)](https://github.com/Nall-chan/SIRO/actions)
[![Run Tests](https://github.com/Nall-chan/SIRO/workflows/Run%20Tests/badge.svg)](https://github.com/Nall-chan/SIRO/actions)  
[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](#2-spenden)
[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](#2-spenden)  

# SIRO Rollo <!-- omit in toc -->

Steuert einen an der SIRO Connector Bridge angelernten Rollo- oder Jalousiemotor und zeigt dessen Zustand an.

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

- Auf, Stopp und Zu sowie Anfahren der am Motor gespeicherten Favoritenposition.
- Fahren auf eine Höhe in Prozent und Stellen der Lamellen in Grad.
- Anzeige von Höhe, Neigung, Spannung und Erreichbarkeit des Motors.
- Meldet der Motor nach einer Fahrt seine Position, werden die Werte sofort übernommen.

## 2. Voraussetzungen

- Symcon ab Version 9.0
- Ein an der Bridge angelernter Motor mit eingestellten Endlagen
- Eine verbundene Instanz des [SIRO Splitter](../SIRO%20Splitter/README.md)

## 3. Software-Installation

Dieses Modul ist Bestandteil der [SIRO Smart Rollos Library](../README.md#3-software-installation).

## 4. Einrichten der Instanzen in IP-Symcon

> [!TIP]
> Die Instanzen über den [SIRO Konfigurator](../SIRO%20Configurator/README.md) anlegen. Er trägt die Adresse des Motors ein und verbindet die Instanz mit dem Splitter.

Unter `Instanz hinzufügen` ist das Modul unter dem Hersteller `SIRO` oder über den Schnellfilter zu finden.

![Instanz hinzufügen](../imgs/create.png)

![Konfiguration](imgs/config.png)

| Eigenschaft                                   | Name             | Typ     | Standardwert | Beschreibung                                                                                              |
| --------------------------------------------- | ---------------- | ------- | :----------: | --------------------------------------------------------------------------------------------------------- |
| Adresse                                       | Address          | string  |     000      | Adresse des Motors an der Bridge, drei Zeichen (Ziffern oder Buchstaben). `000` bedeutet nicht eingestellt. |
| Motor mit Positionsrückmeldung (bidirektional) | PositionFeedback | boolean |     true     | Abwählen für Motoren, die nur Auf, Stopp und Zu kennen und keine Position melden.                          |
| Lamellen (Neigung)                            | Tilt             | boolean |     true     | Abwählen für Rollos ohne Lamellen.                                                                         |

Die Bridge meldet nicht, ob ein Motor seine Position zurückmeldet oder Lamellen hat. Beide Einstellungen sind deshalb von Hand zu setzen.

> [!WARNING]
> Das Abwählen einer der beiden Optionen entfernt die zugehörigen Statusvariablen: ohne Positionsrückmeldung `Höhe`, `Neigung`, `Spannung` und `Erreichbar`, ohne Lamellen `Neigung`. Verknüpfungen, Ereignisse und aufgezeichnete Daten dieser Variablen gehen dabei verloren.

Beispiel für das Ändern per Skript:

```php
IPS_SetProperty(12345, 'Tilt', false);
IPS_ApplyChanges(12345);
```

## 5. Statusvariablen

| Name       | Ident     | Typ     | Bedienbar | Beschreibung                                                                                         |
| ---------- | --------- | ------- | :-------: | ---------------------------------------------------------------------------------------------------- |
| Steuerung  | CONTROL   | integer |    ja     | `Auf` (0), `Stopp` (2), `Favorit` (3), `Zu` (4). Zeigt den letzten Befehl und `Stopp`, sobald der Motor seine Position meldet. |
| Höhe       | LEVEL     | integer |    ja     | Höhe des Behangs in Prozent, 0 = offen, 100 = geschlossen.                                            |
| Neigung    | TILT      | integer |    ja     | Neigung der Lamellen in Grad, 0 bis 180.                                                              |
| Spannung   | POWER     | float   |   nein    | Spannung des Motors in Volt. Nicht jeder Motor liefert diesen Wert.                                   |
| Firmware   | FIRMWARE  | string  |   nein    | Typ und Version des Motors laut Bridge, z. B. `U10`.                                                   |
| Erreichbar | REACHABLE | boolean |   nein    | `Nein`, wenn die Bridge den Motor als nicht erreichbar meldet oder keine Antwort kommt.               |

Die Variable `Firmware` wird gefüllt, wenn der Splitter sich mit der Bridge verbindet oder der Konfigurator geöffnet wird.

> [!NOTE]
> Die Richtung der Höhe (0 = offen) und die Zuordnung der Neigung (0 und 180 Grad) sind der Herstellerdokumentation nicht eindeutig zu entnehmen und nicht an jedem Motortyp geprüft.

## 6. Visualisierung

### Kachel Visualisierung

Im Raster erscheint die Instanz als Rollladen-Kachel mit je einem Schieberegler für Höhe und Neigung.

![Kachel](imgs/tile_instance.png)

Maximiert zeigt die Instanz alle Statusvariablen als Liste. Die Steuerung ist eine Schaltgruppe, Höhe und Neigung sind Schieberegler.

![Kachel Visualisierung](imgs/tile_list.png)

Die Neigung wird von Symcon als Anteil der Drehung angezeigt (z. B. `33 % rechts` für 60 Grad). Skripte und Aktionen arbeiten mit dem Wert in Grad.

### WebFront Visualisierung

Das klassische WebFront zeigt die Symbole der Variablen `Steuerung`, `Spannung`, `Firmware` und `Erreichbar` nicht an.

![WebFront](imgs/webfront.png)

## 7. PHP-Befehlsreferenz

Alle Funktionen liefern `true` bei Erfolg. Im Fehlerfall liefern sie `false` und geben eine Fehlermeldung aus, z. B. wenn der Motor nicht erreichbar ist oder keine Endlagen eingestellt sind.

```php
bool SIRO_Open(integer $InstanzID);
bool SIRO_Close(integer $InstanzID);
bool SIRO_Stop(integer $InstanzID);
```

Fährt das Rollo auf bzw. zu oder stoppt die Fahrt.

```php
SIRO_Open(12345);
```

---

```php
bool SIRO_MoveToFavorite(integer $InstanzID);
```

Fährt die am Motor gespeicherte Favoritenposition (dritte Position) an. Die Position wird am Motor bzw. in der Connector-App gespeichert.

```php
SIRO_MoveToFavorite(12345);
```

---

```php
bool SIRO_Move(integer $InstanzID, integer $Value);
```

Fährt auf die Höhe `$Value` in Prozent, 0 (offen) bis 100 (geschlossen). Nur für Motoren mit Positionsrückmeldung.

```php
SIRO_Move(12345, 80);
```

---

```php
bool SIRO_Tilt(integer $InstanzID, integer $Value);
```

Stellt die Lamellen auf die Neigung `$Value` in Grad, 0 bis 180. Nur für Motoren mit Lamellen.

```php
SIRO_Tilt(12345, 90);
```

---

```php
bool SIRO_MoveTilt(integer $InstanzID, integer $Level, integer $Tilt);
```

Fährt auf die Höhe `$Level` (0 bis 100) und stellt die Lamellen auf `$Tilt` (0 bis 180). Nur für Motoren mit Lamellen.

```php
SIRO_MoveTilt(12345, 50, 150);
```

---

```php
bool SIRO_RequestState(integer $InstanzID);
```

Liest Höhe, Neigung und Spannung vom Motor. Nur für Motoren mit Positionsrückmeldung. Der Rückgabewert sagt aus, ob die Position gelesen wurde; eine fehlende Spannung ist kein Fehler.

```php
SIRO_RequestState(12345);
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
