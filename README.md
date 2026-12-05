[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FSIRO%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/modul-siro-rollos-mit-connector-si7002/133580)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FSIRO%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/v81-v90-q1-2026/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#6-lizenz)
[![Check Style](https://github.com/Nall-chan/SIRO/workflows/Check%20Style/badge.svg)](https://github.com/Nall-chan/SIRO/actions)
[![Run Tests](https://github.com/Nall-chan/SIRO/workflows/Run%20Tests/badge.svg)](https://github.com/Nall-chan/SIRO/actions)  
[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](#3-spenden)
[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](#3-spenden)  

# SIRO Smart Rollos <!-- omit in toc -->

Einbindung von SIRO Rollo- und Jalousiemotoren in Symcon über die RS485-Schnittstelle der SIRO Connector Bridge.

## Inhaltsverzeichnis <!-- omit in toc -->

- [1. Funktionsumfang](#1-funktionsumfang)
  - [Vorbemerkungen](#vorbemerkungen)
    - [Zur Library](#zur-library)
    - [Zur Integration von Geräten](#zur-integration-von-geräten)
- [2. Voraussetzungen](#2-voraussetzungen)
- [3. Software-Installation](#3-software-installation)
- [4. Enthaltene Module](#4-enthaltene-module)
- [5. Anhang](#5-anhang)
  - [1. GUID der Module](#1-guid-der-module)
  - [2. Changelog](#2-changelog)
  - [3. Spenden](#3-spenden)
- [6. Lizenz](#6-lizenz)
- [7. Rechtliche Hinweise](#7-rechtliche-hinweise)

## 1. Funktionsumfang

- Rollos und Jalousien fahren: Auf, Stopp, Zu, Höhe in Prozent, Neigung der Lamellen in Grad, gespeicherte Favoritenposition.
- Rückmeldung der Motoren anzeigen: Höhe, Neigung, Spannung und Erreichbarkeit.
- Die an der Bridge angelernten Motoren auslesen und als Instanzen anlegen.
- Verbindung zur Bridge überwachen und nach einem Ausfall wiederherstellen.
- Ohne Cloud: Die Bridge wird direkt über ihre RS485-Schnittstelle angesprochen.

### Vorbemerkungen

#### Zur Library

Die Library nutzt nur die Steuer- und Abfragebefehle der RS485-Schnittstelle. Das Anlernen von Motoren und das Einstellen der Endlagen erfolgt weiterhin über die Connector-App.

Die Netzwerk-Schnittstelle (WLAN) der Bridge wird nicht unterstützt.

Die Library wurde ohne eigene Hardware anhand der Herstellerdokumentation und der Rückmeldungen von Nutzern entwickelt.

#### Zur Integration von Geräten

Die Motoren müssen in der Connector-App an der Bridge angelernt und ihre Endlagen eingestellt sein. Die Bridge benötigt mindestens die Firmware 0.6.6.

Die RS485-Schnittstelle der Bridge ist eine RJ9-Buchse (4P4C) mit folgender Belegung: 1 = GND, 2 = nicht belegt, 3 = RS485 A, 4 = RS485 B.

## 2. Voraussetzungen

- Symcon ab Version 9.0
- SIRO Connector Bridge mit RS485-Schnittstelle (z. B. SI7002)
- Kabel mit RJ9-Stecker (4P4C) zur Bridge
- RS485-Schnittstelle an Symcon: USB- bzw. serieller Adapter oder ein LAN/RS485-Wandler

## 3. Software-Installation

Über den Module Store in der Symcon Konsole das Modul `SIRO Smart Rollos` hinzufügen.

![Module Store](imgs/install.png)

## 4. Enthaltene Module

- **SIRO Konfigurator** ([Dokumentation](SIRO%20Configurator/README.md))  
  Liest die an der Bridge angelernten Motoren und legt die Instanzen in Symcon an.

- **SIRO Splitter** ([Dokumentation](SIRO%20Splitter/README.md))  
  Stellt die Verbindung zur Bridge her und verteilt die Daten an die Rollos.

- **SIRO Rollo** ([Dokumentation](SIRO%20Roller%20blind/README.md))  
  Steuert einen Motor und zeigt dessen Zustand an.

> [!TIP]
> Mit einer Instanz des Konfigurators beginnen. Symcon legt dabei den Splitter und die serielle Schnittstelle automatisch mit an.

## 5. Anhang

### 1. GUID der Module

| Modul             | Typ          | GUID                                   |
| ----------------- | ------------ | -------------------------------------- |
| SIRO Rollo        | Device       | {742F943E-F3E2-0E3E-8F3D-9ACDDC379D26} |
| SIRO Splitter     | Splitter     | {BC63861A-BEA5-9F77-FC6D-977665E8D839} |
| SIRO Konfigurator | Configurator | {6C11D868-D4A8-501D-ED21-676F59B4A740} |

### 2. Changelog

**Version 1.50:**

> [!IMPORTANT]
> - Symcon 9.0 ist jetzt Voraussetzung.
> - Die Variablen nutzen Darstellungen statt Profile. Das Profil `SIRO.Tilt` wird nicht mehr angelegt und automatisch entfernt, sobald es keine andere Variable mehr verwendet.
> - Die Neigung wird in Grad (0 bis 180) als Lamellenstellung angezeigt, nicht mehr in Prozent.
> - Die Variable Steuerung springt auf `Stopp`, sobald der Motor seine Position meldet.

**Neue Funktionen und Aktionen**

- Rollo: `SIRO_MoveToFavorite` fährt die am Motor gespeicherte Favoritenposition an.
- Splitter: `SIRO_RebootBridge` und die Schaltfläche `Bridge neu starten` starten die Bridge neu.

**Neue Statusvariablen**

- Rollo: `Erreichbar` und `Firmware`. Die Steuerung hat den zusätzlichen Wert `Favorit`.

**Geändertes Verhalten**

- Befehle an mehrere Rollos werden nacheinander mit einer einstellbaren Pause gesendet. Meldet ein Motor „beschäftigt“, wird der Befehl wiederholt.
- Der Splitter überwacht die Verbindung zur Bridge, meldet einen Ausfall als Fehlerstatus und verbindet sich danach wieder. Nach einem Neustart der Bridge werden die Statusmeldungen der Motoren wieder eingeschaltet.
- Nach dem Verbinden liest der Splitter die Position aller Rollos.
- Mehrere Bridges an einem Bus sind möglich: Die Adresse der Bridge kann im Splitter fest eingestellt werden.
- Rollo: Motoren ohne Positionsrückmeldung und Motoren ohne Lamellen lassen sich einstellen; nicht benötigte Variablen entfallen dann.
- Rollo: Adressen dürfen auch Buchstaben enthalten.
- Fehlermeldungen der Motoren erscheinen als übersetzter Klartext. Höhe und Neigung werden vor dem Senden geprüft.
- Der Konfigurator zeigt die Firmware der Motoren, übernimmt für neue Instanzen den in der Bridge hinterlegten Namen und sucht nicht mehr ohne aktive Verbindung.

**Fehlerbehebungen**

- Nach einem Neustart von Symcon kamen keine Statusmeldungen der Rollos mehr an.
- Eine Zeitüberschreitung oder ein unbekannter Fehlercode führte zu einem Abbruch.
- Nach einem Sendefehler ließ sich das Rollo nicht mehr bedienen.
- Eine Statusmeldung des Motors wurde in manchen Fällen als Antwort auf einen Befehl gewertet.
- Im Konfigurator erschien ein Fehlercode als Name des Gerätes.

**Version 1.00:**

- Erste Version

### 3. Spenden

Schenkungen als Unterstützung für den Autor werden hier akzeptiert:

[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](https://paypal.me/Nall4chan)

[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](https://www.amazon.de/hz/wishlist/ls/YU4AI9AQT9F?ref_=wl_share)

## 6. Lizenz

[Custom NC-SA](LICENSE)

## 7. Rechtliche Hinweise

Diese Library steht in keiner Verbindung zur SIRO Antriebs- und Steuerungstechnik GmbH und wird von ihr weder unterstützt noch geprüft.

Die Kenntnisse über das Protokoll stammen aus der Herstellerdokumentation „Gateway RS485 interface“ und aus Rückmeldungen von Nutzern.

Alle genannten Marken sind Eigentum ihrer jeweiligen Inhaber und werden nur zur Bezeichnung kompatibler Geräte verwendet.
