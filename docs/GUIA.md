# Guía: Symfony para quien viene de Laravel

Esta guía recorre el proyecto en el orden en que conviene leerlo. Cada paso dice qué archivo abrir, qué mirar y cómo se haría en Laravel. Al final hay ejercicios para practicar.

Una idea para tener presente desde el principio: **Laravel prioriza la comodidad y Symfony prioriza lo explícito.** En Laravel muchas cosas "simplemente funcionan" (facades, helpers globales, el modelo que se guarda solo). En Symfony casi todo se pide de forma explícita: los servicios llegan por el constructor, la configuración está en YAML o en atributos y la base de datos se escribe cuando tú lo dices. Escribes un poco más, pero siempre sabes de dónde sale cada cosa.

---

## 0. Antes de empezar: el mapa

```
config/packages/   configuración por paquete (security.yaml, doctrine.yaml, twig.yaml…)
src/Controller/    controladores (con las rutas como atributos)
src/Entity/        entidades Doctrine (el equivalente a los modelos)
src/Repository/    consultas a la BD
src/Form/          formularios
src/Security/      Voters (permisos)
templates/         vistas Twig
migrations/        migraciones generadas por Doctrine
tests/             Unit, Integration y Functional
```

Comandos que vas a usar siempre:

```bash
php bin/console list                    # todo lo que hay (como php artisan list)
php bin/console debug:router            # rutas (php artisan route:list)
php bin/console debug:container Voter   # servicios registrados
php bin/console debug:config security   # configuración final de un paquete
php bin/console make:entity             # generadores (MakerBundle ≈ php artisan make:*)
```

| Laravel | Symfony |
|---|---|
| `php artisan` | `php bin/console` |
| `routes/web.php` | `#[Route]` en el controlador |
| Modelo Eloquent | Entidad + Repositorio (Doctrine) |
| Migración escrita a mano | Migración **generada** desde las entidades |
| Seeder | Fixture |
| FormRequest | Constraints en la entidad + Form |
| Policy | Voter |
| Middleware `auth` | Firewall + `access_control` |
| Blade | Twig |
| Facade / helper global | Servicio inyectado |
| ServiceProvider | Autowiring (casi nunca hace falta registrar nada) |
| Feature test | `WebTestCase` |

---

## 1. La entidad: `src/Entity/WorkOrder.php`

Ábrela y fíjate en tres cosas.

**1.1. Es una clase PHP normal.** No hereda de nada. En Eloquent, `$order->save()` existe porque el modelo hereda de `Model`. En Doctrine la entidad no sabe guardarse: quien guarda es el **EntityManager**. Este patrón se llama *Data Mapper* (Eloquent usa *Active Record*). Es la diferencia más grande entre los dos frameworks.

**1.2. Las columnas se declaran con atributos.**

```php
#[ORM\Column(length: 6)]
private ?string $vehiclePlate = null;
```

En Laravel defines la columna en la migración y el modelo no la menciona. Aquí es al revés: **la entidad es la fuente de verdad** y la migración se genera a partir de ella:

```bash
php bin/console make:migration              # compara entidades vs BD y escribe el SQL
php bin/console doctrine:migrations:migrate
```

Abre `migrations/Version...php` y verás el SQL que generó. Siempre conviene revisarlo antes de aplicarlo.

Ojo: ese SQL es **de MySQL** (`AUTO_INCREMENT`, `JSON`, `ENGINE = InnoDB`). Doctrine genera la migración para el motor al que estás conectado, así que **las migraciones no son portables**. Este proyecto empezó en SQLite y, al pasarlo a MySQL, hubo que borrar la migración y generarla de nuevo. Las entidades no cambiaron ni una línea.

**1.3. La relación es un objeto, no un id.**

```php
#[ORM\ManyToOne]
private ?User $assignedTo = null;
```

`$order->getAssignedTo()` devuelve un `User`, no un `user_id`. Doctrine crea la columna `assigned_to_id` por ti.

**1.4. El enum se guarda solo.** `#[ORM\Column(enumType: WorkOrderStatus::class)]` guarda `'done'` en la BD y te devuelve `WorkOrderStatus::Done`. Es como un cast a enum en Eloquent.

**1.5. La conexión: `.env` y `config/packages/doctrine.yaml`.**

```
DATABASE_URL="mysql://root:@127.0.0.1:3306/ordenes_trabajo?serverVersion=8.4.0&charset=utf8mb4"
```

Es el equivalente a `DB_CONNECTION`, `DB_HOST`, etc. de Laravel, pero en una sola URL. Tres detalles:

- `serverVersion` le dice a Doctrine qué SQL puede usar sin tener que preguntarle al servidor.
- `.env` se sube al repo con valores de ejemplo. Tus datos reales van en `.env.local`, que está en `.gitignore`. Es como `.env.example` y `.env` en Laravel, pero al revés.
- En `doctrine.yaml` se fija `engine: InnoDB`. Si el servidor crea tablas MyISAM por defecto (pasa en algunos cPanel), no hay transacciones ni claves foráneas, y reglas como `ON DELETE SET NULL` dejan de funcionar sin dar ningún error.

Doctrine tiene dos capas: **DBAL** (la conexión y el SQL, lo que cambia según el motor) y **ORM** (entidades, `persist()`, repositorios). Tu código usa el ORM, por eso no se enteró del cambio de SQLite a MySQL.

> **Pregunta de entrevista:** ¿qué diferencia hay entre Active Record y Data Mapper?
> Active Record: el objeto sabe guardarse (`$model->save()`), es más simple y queda acoplado a la BD. Data Mapper: la entidad es PHP puro y un mapper (el EntityManager) la persiste. Las entidades se testean sin BD y el dominio no depende del ORM.

---

## 2. Guardar datos: `persist()` y `flush()`

Abre `src/Controller/WorkOrderController.php`, método `new()`:

```php
$em->persist($workOrder); // "Doctrine, empieza a seguir este objeto"
$em->flush();             // "ahora escribe todos los cambios pendientes"
```

Y en `edit()` solo hay `flush()`, sin `persist()`. ¿Por qué? Porque el objeto **vino de la BD**, así que Doctrine ya lo sigue. Este mecanismo se llama **Unit of Work**: Doctrine recuerda cómo estaba cada objeto al cargarlo y en el `flush()` calcula qué cambió y escribe solo eso, todo en una transacción.

Consecuencia práctica: si cambias una entidad y olvidas el `flush()`, **no se guarda nada**. En Laravel el equivalente sería olvidar el `save()`.

---

## 3. Consultas: `src/Repository/WorkOrderRepository.php`

En Eloquent escribirías un scope o `WorkOrder::where(...)->get()`. En Doctrine las consultas van en el **repositorio**:

```php
$this->createQueryBuilder('o')
    ->leftJoin('o.assignedTo', 'm')
    ->addSelect('m')
    ->andWhere('o.assignedTo = :user')
    ->setParameter('user', $user)
```

- `'o'` es un alias. Se consulta sobre **entidades y propiedades** (`o.assignedTo`), no sobre tablas y columnas. Este lenguaje se llama DQL.
- `addSelect('m')` trae al mecánico en la misma consulta. Sin esa línea, al mostrar el nombre de cada mecánico Doctrine haría una consulta por OT (el problema N+1). Es el `with('assignedTo')` de Eloquent.
- Para consultas simples no hace falta escribir nada: `find($id)`, `findBy(['status' => ...])`, `findOneBy(...)` y `count([])` ya existen.

---

## 4. Validación: los `#[Assert\...]` de la entidad

En Laravel validas el **request** con un FormRequest. En Symfony se valida el **objeto**: las reglas viven en la entidad, junto al dato.

```php
#[Assert\Regex(pattern: self::PLATE_PATTERN, message: 'La patente debe tener el formato AB1234 o BCDF12.')]
private ?string $vehiclePlate = null;
```

Ventaja: la regla es la misma venga el dato de un formulario, de una API o de un comando de consola.

**Reglas entre campos.** "No se termina una OT sin costo" depende de dos campos, así que no cabe en una sola propiedad. Para eso está `#[Assert\Callback]`: un método de la entidad que recibe el contexto y agrega la violación en el campo que corresponde (`->atPath('laborCost')`).

**Normalizar antes de validar.** `setVehiclePlate()` convierte `ab-12 34` en `AB1234`. El formulario llama al setter y después valida, así que la validación ve el dato ya limpio.

Pruébalo sin formulario: `tests/Integration/WorkOrderValidationTest.php` valida objetos directamente con el `ValidatorInterface`.

---

## 5. Formularios: `src/Form/WorkOrderType.php`

Esto **no existe en Laravel**. Un FormType describe los campos una vez y Symfony se encarga de:

1. Renderizarlos (`{{ form_row(form.vehiclePlate) }}` genera label, input y errores).
2. Leer el request (`$form->handleRequest($request)`).
3. Convertir tipos: string → int, `'done'` → `WorkOrderStatus::Done`, `'3'` → el `User` con id 3.
4. Copiar los valores a la entidad con los setters.
5. Validarla (`$form->isValid()` ejecuta las constraints del paso 4).
6. Agregar el token CSRF.

Detalles a mirar:

- `EnumType` arma el `<select>` a partir del enum.
- `EntityType` arma un `<select>` con usuarios de la BD. El `query_builder` filtra solo a los mecánicos.
- `allow_assignment` es una **opción propia**: el controlador decide si el campo "Asignada a" aparece (sí para el jefe, no para el mecánico). Si un mecánico intenta mandar ese campo a mano, el formulario lo ignora, porque **no existe** en su versión del form.

El patrón del controlador siempre es el mismo:

```php
$form = $this->createForm(WorkOrderType::class, $workOrder);
$form->handleRequest($request);

if ($form->isSubmitted() && $form->isValid()) {
    $em->flush();
    return $this->redirectToRoute(...);   // Post/Redirect/Get
}

return $this->render('...', ['form' => $form]);  // responde 422 si hubo errores
```

---

## 6. Seguridad, parte 1: quién eres (`config/packages/security.yaml`)

La seguridad de Symfony tiene dos mitades. La primera es la **autenticación**: saber quién eres.

- **provider**: de dónde salen los usuarios (la entidad `User`, buscada por `email`).
- **firewall** `main` con `form_login`: el firewall intercepta el POST a `/login`, verifica la contraseña y crea la sesión. Por eso `SecurityController::login()` solo **muestra** el formulario y no procesa nada.
- **access_control**: reglas por URL. Aquí `/login` es público y todo lo demás exige `ROLE_USER`. Es como poner el middleware `auth` a todas las rutas.
- **role_hierarchy**: `ROLE_ADMIN` incluye `ROLE_MECHANIC`, que incluye `ROLE_USER`.
- **login_throttling**: después de 5 intentos fallidos en un minuto (mismo correo, misma IP) el firewall rechaza el login aunque la contraseña sea correcta. Usa el componente `symfony/rate-limiter`, que guarda los contadores en el caché. Es el `throttle` de Laravel, pero sin escribir middleware.
- **logout** con `enable_csrf: true`: la ruta `/logout` solo acepta POST y el firewall exige el token antes de cerrar la sesión. Por eso el botón "Salir" es un formulario y no un link: un link (GET) lo podría disparar cualquier página ajena con un `<img src="/logout">`.

---

## 7. Seguridad, parte 2: qué puedes hacer (el Voter)

La segunda mitad es la **autorización**. Abre `src/Security/Voter/WorkOrderVoter.php`.

Un Voter responde dos preguntas:

1. `supports()`: "¿este permiso sobre este objeto es asunto mío?". Si no, se **abstiene** y deciden otros voters.
2. `voteOnAttribute()`: "¿lo concedo?".

Se usa en tres lugares, y en los tres es **el mismo Voter**:

```php
// En el controlador, antes de entrar al método (403 si niega)
#[IsGranted(WorkOrderVoter::EDIT, subject: 'workOrder')]

// En el código
$this->isGranted(WorkOrderVoter::EDIT, $workOrder);
```

```twig
{# En la vista: el botón solo aparece si el permiso se concede #}
{% if is_granted('WORK_ORDER_EDIT', work_order) %}
```

Así la regla vive en un solo lugar: el botón y la ruta nunca se contradicen.

**Rol vs. Voter.** Crear una OT se protege con `#[IsGranted('ROLE_ADMIN')]` porque no depende de ninguna OT en particular. Editar se protege con el Voter porque depende de **esa** OT (si está asignada a ti, si está terminada). Regla práctica: si el permiso depende del objeto, va en un Voter.

**¿Por qué el Voter usa `AccessDecisionManager` y no `$user->getRoles()`?** Porque `getRoles()` devuelve solo los roles guardados y no aplica la jerarquía. Si mañana agregas `ROLE_SUPERADMIN: [ROLE_ADMIN]`, el AccessDecisionManager lo respeta y `getRoles()` no.

**`$vote?->addReason(...)`** (Symfony 7.3+) deja escrito por qué se negó el acceso. Aparece en el profiler y en los logs. Lo verás en la salida de los tests: `Access Denied. La OT está terminada...`.

---

## 8. Twig: `templates/`

Si sabes Blade, Twig se aprende en una tarde:

| Blade | Twig |
|---|---|
| `{{ $order->vehiclePlate }}` | `{{ order.vehiclePlate }}` (llama a `getVehiclePlate()` solo) |
| `@if (...) @endif` | `{% if ... %}{% endif %}` |
| `@foreach` | `{% for order in work_orders %}` |
| `@extends` / `@section` | `{% extends %}` / `{% block %}` |
| `@include` | `{{ include('...', {var: valor}) }}` |
| `@can('update', $order)` | `{% if is_granted('WORK_ORDER_EDIT', order) %}` |
| `{{ route('x') }}` | `{{ path('x') }}` |
| `@csrf` | `{{ csrf_token('id') }}` (en los FormType va solo) |

Twig escapa todo por defecto, igual que `{{ }}` en Blade. Para no escapar se usa `|raw`, con el mismo cuidado que `{!! !!}`.

---

## 9. Tests: `tests/`

Hay tres niveles, del más rápido al más completo:

| Tipo | Archivo | Base | Qué arranca |
|---|---|---|---|
| Unitario | `Unit/Security/WorkOrderVoterTest.php` | `TestCase` | Nada: instancia el Voter a mano |
| Integración | `Integration/WorkOrderValidationTest.php` | `KernelTestCase` | El contenedor, para usar el validador real |
| Funcional | `Functional/WorkOrderControllerTest.php` y `Functional/SecurityTest.php` | `WebTestCase` | La app entera + un navegador simulado |

Cosas para mirar:

- **Data providers** (`#[DataProvider('permissionMatrix')]`): una sola prueba recorre toda la matriz de permisos. Si alguien rompe una regla, el nombre del caso que falla dice cuál (`'otro mecánico no edita'`).
- **`$client->loginUser($user)`**: entra sin pasar por el formulario (como `actingAs()` en Laravel). `SecurityTest` sí usa el formulario de login de verdad.
- **`submitForm('Crear OT', [...])`**: busca el botón por su texto, llena el formulario y lo envía con el token CSRF incluido.
- **BD limpia en cada test**: los tests usan su propia base (`ordenes_trabajo_test`, por el `dbname_suffix` de `doctrine.yaml`). DAMADoctrineTestBundle abre una transacción antes de cada test y la revierte al terminar, así nada de lo que un test inserta llega al siguiente. Es el `RefreshDatabase` de Laravel. Por eso las tablas deben ser InnoDB: con MyISAM no hay rollback.
- **El caché no se revierte con la transacción**: el límite de intentos guarda sus contadores en el caché (en disco), no en la BD. Por eso `SecurityTest::setUp()` vacía el pool `cache.rate_limiter`; si no, los intentos fallidos de un test bloquearían el login en el siguiente. Ojo: un caché en memoria (`cache.adapter.array`) no sirve aquí, porque el cliente de test limpia los servicios entre un request y otro y el contador volvería a cero.
- **El esquema de test se crea con las migraciones**, no a mano: `php bin/console doctrine:migrations:migrate -n --env=test`. Si agregas una migración y olvidas este paso, los tests fallan con "columna desconocida".

```bash
php bin/phpunit                          # todo
php bin/phpunit --filter Voter           # solo un archivo o test
php bin/phpunit --testdox                # salida legible, como documentación
```

Las líneas `[error] ... AccessDeniedHttpException` en la salida **son esperadas**: son los 403 que los tests provocan a propósito.

---

## 10. El viaje de un request

Para fijar todo, esto es lo que pasa cuando un mecánico guarda el formulario de edición:

1. `POST /ordenes/7/editar` llega a `public/index.php`.
2. El **firewall** carga al usuario desde la sesión.
3. `access_control` comprueba `ROLE_USER`.
4. El **router** encuentra `WorkOrderController::edit`.
5. El `EntityValueResolver` convierte `{id}=7` en un `WorkOrder` (404 si no existe).
6. `#[IsGranted(EDIT)]` le pregunta al **Voter** (403 si niega).
7. El **formulario** lee el POST, convierte tipos, llama a los setters y **valida**.
8. Si es válido, `flush()` escribe el `UPDATE` y se redirige con 303.
9. Si no, Twig vuelve a dibujar el formulario con errores y responde 422.

Si puedes contar este recorrido en una entrevista, sabes cómo funciona Symfony.

---

## 11. Ejercicios

Hazlos en orden. Cada uno practica una pieza. Después de cada uno, corre `php bin/phpunit` y agrega un test que lo cubra.

**Nivel 1: entidad y migración**
1. Agrega a `WorkOrder` un campo `kilometraje` (`?int`, opcional, `PositiveOrZero`). Usa `php bin/console make:entity WorkOrder` para ver qué genera el maker, luego `make:migration` y `doctrine:migrations:migrate` (y otra vez con `--env=test` para la base de los tests). Agrégalo al formulario y a `show`.

**Nivel 2: validación**
2. Una OT "En proceso" debe tener un mecánico asignado. Agrégalo al `Callback` existente, con el error en `assignedTo`. Test en `WorkOrderValidationTest`.

**Nivel 3: consultas**
3. Agrega un filtro por estado en el listado (`/ordenes?estado=pending`). Lee el parámetro con `#[MapQueryParameter] ?WorkOrderStatus $estado = null` en `index()` y pásalo a `findVisibleTo()`.

**Nivel 4: Voter**
4. Nueva regla: el jefe puede **reabrir** una OT terminada (volver a "En proceso"), pero un mecánico no. Crea un permiso `WORK_ORDER_REOPEN`, una ruta `POST /ordenes/{id}/reabrir` y un botón visible solo para quien tenga el permiso. Agrega los casos a `permissionMatrix()`.

**Nivel 5: nueva entidad con relación**
5. Crea `WorkOrderItem` (repuesto: nombre, cantidad, precio unitario) con `ManyToOne` hacia `WorkOrder` y `OneToMany` de vuelta, con `cascade: ['persist']` y `orphanRemoval: true`. Muestra el total de la OT. Aquí vas a aprender `Collection`, `addItem()` y `removeItem()`, que es lo más distinto a Eloquent.

**Nivel 6: un servicio**
6. Saca la lógica de "terminar una OT" a un servicio `src/Service/WorkOrderCloser.php` que valide, cambie el estado y haga `flush()`. Inyéctalo en el controlador por el constructor. No hace falta registrarlo en ningún lado: el autowiring lo encuentra.

---

## 12. Para seguir aprendiendo

- Documentación oficial: <https://symfony.com/doc/current/index.html>. Lee en este orden: *Controller*, *Routing*, *Doctrine*, *Forms*, *Validation*, *Security*, *Testing*.
- *Symfony: The Fast Track* (libro oficial gratuito): <https://symfony.com/book>.
- SymfonyCasts tiene cursos en video muy buenos (en inglés, parte gratis).
- Cuando algo no funcione: `php bin/console debug:...` y el **profiler** (en dev, la barra inferior del navegador muestra consultas SQL, decisiones de seguridad, formularios y logs de cada request).
