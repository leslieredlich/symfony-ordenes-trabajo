# Órdenes de trabajo · Symfony 7.4

[![CI](../../actions/workflows/ci.yml/badge.svg)](../../actions/workflows/ci.yml)

CRUD de órdenes de trabajo (OT) para un taller mecánico, hecho en **Symfony 7.4 LTS** con **Doctrine ORM**, permisos por **Voter**, validación con **constraints** y tests en **PHPUnit**.

Es un proyecto chico a propósito: muestra cómo se arma una funcionalidad completa en Symfony, de la entidad al test, sin código de relleno.

## Qué hace

- Dos roles: **jefe de taller** (`ROLE_ADMIN`) y **mecánico** (`ROLE_MECHANIC`).
- El jefe crea, edita, asigna y elimina OT.
- Un mecánico ve y edita **solo las OT asignadas a él**, no las reasigna y no elimina.
- Una OT **terminada queda cerrada**: nadie la edita.
- Validación: patente chilena (`AB1234` o `BCDF12`, se normaliza `ab-12 34` → `AB1234`), campos obligatorios, costo no negativo y una regla entre campos: **no se termina una OT sin costo de mano de obra**.
- Login con formulario y límite de intentos (5 fallidos por minuto), logout por POST con token, CSRF en todos los formularios y UI responsive con Bootstrap 5.

## Cómo está hecho

| Pieza | Archivo | Qué muestra |
|---|---|---|
| Entidades | [`src/Entity/`](src/Entity/) | Mapeo Doctrine con atributos, relación `ManyToOne`, enum PHP como columna |
| Validación | [`src/Entity/WorkOrder.php`](src/Entity/WorkOrder.php) | `NotBlank`, `Length`, `Regex`, `PositiveOrZero` y `Callback` para la regla entre campos |
| Permisos | [`src/Security/Voter/WorkOrderVoter.php`](src/Security/Voter/WorkOrderVoter.php) | Voter con VIEW / EDIT / DELETE, jerarquía de roles y motivo del rechazo |
| Formulario | [`src/Form/WorkOrderType.php`](src/Form/WorkOrderType.php) | `EnumType`, `EntityType` con query builder y una opción propia (`allow_assignment`) |
| Seguridad | [`config/packages/security.yaml`](config/packages/security.yaml) | `form_login`, `login_throttling`, logout con CSRF, jerarquía de roles y `access_control` |
| Controlador | [`src/Controller/WorkOrderController.php`](src/Controller/WorkOrderController.php) | Rutas y `#[IsGranted]` con atributos, conversión automática `{id}` → entidad, PRG con 303 |
| Consultas | [`src/Repository/WorkOrderRepository.php`](src/Repository/WorkOrderRepository.php) | QueryBuilder con `JOIN` + `addSelect` para evitar N+1 |
| Tests | [`tests/`](tests/) | Unitario (Voter), integración (validación) y funcional (HTTP + BD) |
| CI | [`.github/workflows/ci.yml`](.github/workflows/ci.yml) | Contra un MySQL 8.4 real: `composer audit`, lint, validación del mapeo, migraciones desde cero y tests |

## Levantarlo en local

Requisitos: PHP 8.2+ con `pdo_mysql`, Composer y MySQL 8.4 o superior (tablas InnoDB, utf8mb4).

La conexión por defecto es `root` sin contraseña en `127.0.0.1:3306` (lo habitual en WAMP/XAMPP). Si la tuya es distinta, no edites `.env`: crea un `.env.local` (no se sube al repo) con tu `DATABASE_URL`.

```bash
composer install
php bin/console doctrine:database:create
php bin/console doctrine:migrations:migrate -n
php bin/console doctrine:fixtures:load -n
php -S 127.0.0.1:8000 -t public
```

Abre <http://127.0.0.1:8000> e ingresa con:

| Usuario | Contraseña | Rol |
|---|---|---|
| `jefe@taller.cl` | `jefe1234` | Jefe de taller |
| `mecanico1@taller.cl` | `mecanico1234` | Mecánico |
| `mecanico2@taller.cl` | `mecanico1234` | Mecánico |

## Tests

Los tests usan su propia base, `ordenes_trabajo_test`. Se prepara una vez:

```bash
php bin/console doctrine:database:create --env=test
php bin/console doctrine:migrations:migrate -n --env=test
php bin/phpunit
```

Cada test corre dentro de una transacción que se revierte al terminar ([DAMADoctrineTestBundle](https://github.com/dmaicher/doctrine-test-bundle)), así la base queda vacía y ningún test depende de otro. Si una migración nueva cambia el esquema, se vuelve a correr el `migrate --env=test`.

41 tests: la matriz completa de permisos del Voter, las reglas de validación, los flujos HTTP (crear, validar con 422, listar por rol, 403, editar, eliminar con CSRF) y la autenticación (login, bloqueo tras 5 intentos fallidos, logout solo por POST con token).

## Guía

[`docs/GUIA.md`](docs/GUIA.md) explica el proyecto paso a paso para quien viene de Laravel.
