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
Theme ZIP uploads are checked for content before anything is unpacked. Functions, methods and classes in theme views come from an allow list built from what the existing themes use; a new helper must be added there before an uploaded theme can call it. Calls whose target cannot be read from the file follow strict rules: only variables that always hold a closure, literal closures and plain allowed function names may be called or used as callbacks. It is a guard, not a sandbox, because theme views still run as PHP on the server; only trusted themes should be uploaded.

## Tried and ruled out
A deny list of dangerous names. A review found 27 working bypasses in it (view renderer methods, service locators, aliased imports, less known file functions), and adding names would only have repeated that.

Checking only for forbidden names in callback arguments. A probe got past it with a variable holding "sys"."tem", an escaped string, a foreach or reference that overwrote a closure variable, namespace\system(), and the PHP 8.5 pipe operator.

## Watch out
An allowed name is not enough on its own: check what its arguments can do too. The request reader for query values can run any function through a filter callback, and query builder methods accept raw SQL. Reading properties is also an allow list, because the session can be written and the database password read that way.

Never allow a function that takes a callable unless its callback argument is checked too. View names must be fixed and have no extension, because the framework runs any file it is given, even an uploaded image.

A view that calls a closure handed over from another file is rejected, since the file alone cannot show it is not a string. Write $var->__invoke(...) instead; a string has no methods.

In the code: app/Libraries/ThemeContentInspector.php, called from SettingController::uploadTheme().
