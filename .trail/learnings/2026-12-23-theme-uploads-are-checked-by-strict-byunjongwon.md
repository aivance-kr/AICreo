---
title: "Theme uploads are checked by strict rules, not a sandbox"
author: Byunjongwon
date: 2026-12-23
branch: feature/theme-content-inspection
id: l-b9315b4b
scope: repo
status: active
src: agent
touches:
  - app/Controllers/Admin/SettingController.php
  - app/Views/admin/settings/theme.php
  - docs/manual.md
---

## Decided
Theme ZIP uploads are checked for content before anything is unpacked. The check is a deny list plus strict rules for calls whose target cannot be read from the file: only variables that always hold a closure, literal closures and plain allowed function names may be called or used as callbacks. It is a guard, not a sandbox, because theme views still run as PHP on the server; only trusted themes should be uploaded.

## Tried and ruled out
Checking only for forbidden names in callback arguments. A probe got past it with a variable holding "sys"."tem", an escaped string, a foreach or reference that overwrote a closure variable, namespace\system(), and the PHP 8.5 pipe operator.

## Watch out
A view that calls a closure handed over from another file is rejected, since the file alone cannot show it is not a string. Write $var->__invoke(...) instead; a string has no methods.

In the code: app/Libraries/ThemeContentInspector.php, called from SettingController::uploadTheme().
