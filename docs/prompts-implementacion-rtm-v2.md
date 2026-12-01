# Prompts de implementación por etapas — Plataforma RTM (Drupal) — v2

Versión base histórica: [`docs/prompts-implementacion-rtm.md`](prompts-implementacion-rtm.md)  
Motivo de la v2: Adaptar todos los prompts al **repositorio existente `prodepem_rtm`** (Drupal 11.2.8 con Lando/MySQL 8.0, módulos `prodepem_solicitudes_rtm` y `gestion_cobranzas` ya activos), evitando instrucciones de "proyecto desde cero", protegiendo los flujos actuales contra regresiones y definiendo la migración/convivencia de catálogos existentes.

Este documento contiene un prompt por etapa para implementar con un asistente de código las funcionalidades definidas en [`docs/spec-rtm-v2.md`](spec-rtm-v2.md). Cada etapa deja algo funcional, compatible con lo ya existente y probado antes de pasar a la siguiente.

## Cómo usarlo

1. Usa `docs/spec-rtm-v2.md` como fuente de verdad de la especificación (preservando `docs/spec-rtm.md` como histórico).
2. Pega la sección **Contexto común** en el `CLAUDE.md` del repositorio (o al inicio de cada prompt si tu herramienta no lo lee).
3. Ejecuta las etapas en orden, una por sesión o rama. No pases a la siguiente sin que los criterios de cierre y pruebas de no regresión estén en verde.
4. Al terminar cada etapa, pide un commit con el mensaje sugerido y revisa el diff antes de fusionar.

## Mapa de etapas

| Etapa | Entrega | Depende de |
| --- | --- | --- |
| 0 | Adecuación de repo existente, módulos contrib faltantes, esqueletos `rtm_core`/`rtm_refacil`/`rtm_theme`, config sync y tooling | — |
| 1 | Organizaciones (`rtm_cda`), migración opcional desde taxonomía `cdas`, roles/permisos y gestión de usuarios por CDA | 0 |
| 2 | Entidades de configuración: tipos de solicitud (`service_request_type`) y modos de pago (`payment_mode`) | 1 |
| 3 | Tarifario: taxonomía `vehicle_type` (con migración opcional desde `tipos_de_vehiculos_para_soat`), tarifas, SOAT simulado, calculadores e importación Excel | 2 |
| 4 | Solicitudes de servicio (`service_request`): entidad, formulario, estados, control de acceso y convivencia con webform RTM actual | 3 |
| 5 | Pagos: entidades, relación M:N, saldos, cupo, pagos manuales, órdenes PDF y acceso | 4 |
| 6 | Integración Refácil Pay API 2.0 | 5 |
| 7 | Procesos automáticos: vencimientos, recordatorios, conciliación | 6 |
| 8 | Menú, listados y vistas por rol sin colisionar con rutas/vistas legadas | 5 |
| 9 | Tablero `/panel` y reportes `/reportes` (separados de Reportes Equidad) | 8 |
| 10 | Login profesional y redirección por rol | 1 |
| 11 | Notificaciones por correo (convivencia/transición desde `smtp` a `symfony_mailer`) | 7 |
| 12 | Endurecimiento, pruebas E2E, no regresión y certificación Refácil | todas |

Las etapas 8, 10 y 11 pueden avanzar en paralelo con otras una vez cumplidas sus dependencias.

---

## Contexto común

```text
Proyecto: modificación y ampliación de la plataforma existente `prodepem_rtm` en Drupal 11.2+ para gestionar solicitudes de servicio PRODEPEM (RTM y SOAT) y cobrarlas en línea con la pasarela Refácil. La especificación completa está en docs/spec-rtm-v2.md; es la fuente de verdad. Si algo de este prompt contradice el spec, gana el spec y me lo señalas.

Estado actual del repositorio (NO es desde cero):
- Entorno local: Lando (`.lando.yml`, PHP 8.3, MySQL 8.0, Apache, Drush 13.6). No usar DDEV ni ejecutar `drush site:install` sobre la base de datos existente.
- Módulos existentes que deben seguir funcionando SIN regresiones:
  * `web/modules/prodepem_solicitudes_rtm`: webforms (`solicitud_de_revision_tecnico_me`, `formulario_touch`, `formulario_equidad_seguros`, `formulario_equidad_seguros_prode`, `formulario_seguro_educativo`, `formulario_pago_seguro_educativo`), reportes Equidad (`/admin/config/prodepem/rtm-admin/reportes-equidad/*`), PDFs con Dompdf, AJAX (`/ajax/*`) y REST (`/api/rtm/*`).
  * `web/modules/custom/gestion_cobranzas`: acciones y recursos de cobranzas.
- Paquetes ya instalados en `composer.json`: `dompdf/dompdf`, `drupal/views_data_export`, `drupal/smtp`, `drupal/webform`, `drupal/webform_views`, `drupal/paragraphs`, `drupal/restui`, `phpoffice/phpword`.
- El directorio `private/` ya existe en la raíz del proyecto (fuera de `web/`).

Convenciones para lo nuevo:
- PHP 8.3, Drupal 11, Composer. Código nuevo únicamente en `web/modules/custom/rtm_core`, `web/modules/custom/rtm_refacil` y `web/themes/custom/rtm_theme` (base: Olivero o Starterkit, sin depender de Claro/Gin en el front).
- No modificar archivos de `prodepem_solicitudes_rtm` ni `gestion_cobranzas` salvo que la etapa indique explícitamente un punto de integración o migración.
- Entidades custom con clases y atributos PHP de Drupal 11 (`ContentEntityType` / `ConfigEntityType`), handlers propios de acceso, formularios y list builders. Nada de nodos para `service_request` ni `payment`.
- Machine names, campos, estados, roles y permisos exactamente como en `docs/spec-rtm-v2.md`.
- Moneda COP, decimal(12,2). Fechas en `America/Bogota`.
- Servicios inyectados por contenedor; nada de `\Drupal::` en clases nuevas (aunque el código legado existente lo use, no imitar ese patrón).
- Configuración exportada (`config/sync`) y `config_split` para dev/qa/prod.
- Secretos (credenciales Refácil, `HASH_KEY`) solo vía módulo `key` con proveedor de variable de entorno; nunca en código, config exportada ni logs.
- Pruebas: PHPUnit (Unit, Kernel, Functional). Cada etapa agrega sus pruebas y deja la suite en verde sin romper lo existente.
- Calidad: phpcs con estándar Drupal y DrupalPractice, phpstan nivel 6 sin errores nuevos sobre `rtm_core` y `rtm_refacil`.
- Textos de interfaz en español (Colombia), traducibles con `t()` / `$this->t()`.
- Antes de escribir código, inspecciona el estado real del repo/BD (`lando drush status`, `composer.json`, `.gitignore`) y resume en 5–10 líneas tu plan para la etapa; espera mi confirmación si algo del spec es ambiguo.
- Al terminar: lista de archivos creados/modificados, comandos para probar y mensaje de commit sugerido.
```

---

## Etapa 0 — Adecuación de repositorio existente, módulos contrib y tooling

```text
Lee docs/spec-rtm-v2.md completo (en especial secciones 1, 1.1, 7 y 10).

Objetivo: preparar el repositorio existente `prodepem_rtm` (sin recrearlo ni reinstalar Drupal) con los paquetes faltantes, esqueletos nuevos, config sync y tooling de calidad.

Tareas:
1. Verificar el estado actual del proyecto (`composer.json`, `.lando.yml`, `.gitignore`, `lando drush status`). Exportar una línea base de configuración actual antes de introducir cambios si `config/sync` aún no está poblado.
2. Revisar `.gitignore`: actualmente ignora `/config/sync`; ajustarlo para versionar `config/sync` y `config/splits` (manteniendo ignorados secretos, `.env`, `settings.php`, `private/` y `web/sites/*/files`).
3. Instalar con Composer SOLO los módulos/librerías faltantes del spec (ya están instalados `views_data_export`, `dompdf/dompdf`, `smtp`, `webform`, `webform_views`, `paragraphs`, `restui`):
   - `phpoffice/phpspreadsheet` (actualmente solo está `phpword`).
   - `drupal/views_bulk_operations`, `drupal/better_exposed_filters`, `drupal/charts` (con un proveedor), `drupal/entity_print` (configurar para reutilizar `dompdf/dompdf` ya instalado), `drupal/key`, `drupal/config_split`, `drupal/betterlogin` (verificar compatibilidad real con Drupal 11.2; si no existe versión compatible, reportarlo para usar el plan B del spec), `drupal/login_redirect_per_role`, `drupal/symfony_mailer` (no desinstalar `drupal/smtp` aún para no romper correos actuales de Webform; documentar convivencia), `drupal/honeypot`, `drupal/password_policy`, `drupal/tfa`, `drupal/flood_control` y `drupal/email_registration` (si se confirma login por correo).
   - Paquetes `require-dev`: `phpunit/phpunit`, `drupal/core-dev`, `drupal/coder`, `mglaman/phpstan-drupal` (o verificar los disponibles en Drupal 11.2).
4. Crear los módulos vacíos en `web/modules/custom/`: `rtm_core` y `rtm_refacil` (`info.yml` con `core_version_requirement: ^11`, `services.yml`, `permissions.yml`, `routing.yml`) y el tema `web/themes/custom/rtm_theme` con libraries y regiones básicas, SIN activarlo aún como tema por defecto del sitio para no alterar los formularios actuales.
5. Configurar `config_split` con splits `dev`, `qa` y `prod` respetando los módulos que ya usa el proyecto.
6. Verificar la configuración de `$settings['file_private_path']` apuntando a `../private` (el directorio `private/` ya existe en la raíz del proyecto).
7. Agregar `phpcs.xml`, `phpstan.neon` (acotado inicialmente a `web/modules/custom/rtm_*` para no fallar por código legado) y `phpunit.xml.dist`; agregar scripts Composer `"lint"` y `"test"`.
8. Pipeline de CI (GitHub Actions) que corra lint y pruebas sobre los módulos nuevos.

Criterios de cierre:
- `lando start` + `lando drush cr` mantiene operativo todo lo existente (`prodepem_solicitudes_rtm` y `gestion_cobranzas`) con `rtm_core` y `rtm_refacil` habilitados.
- `composer lint` y `composer test` pasan.
- `config/sync` y `config/splits` exportados y versionados.

Commit sugerido: "chore: preparar módulos base rtm_core/rtm_refacil, contrib faltantes y tooling sobre repo existente"
```

---

## Etapa 1 — Organizaciones CDA, roles y permisos

```text
Lee docs/spec-rtm-v2.md, sección 2 (Roles y permisos, Organizaciones y roles dentro de la organización, Permisos custom) y sección 4 (`rtm_cda` y extensión de `user`).

Objetivo: organizaciones CDA con usuarios propios, roles y control de cupo de usuarios, coexistiendo con los roles y usuarios ya existentes en la base de datos.

Tareas:
1. Inspeccionar primero los roles existentes en la BD (`lando drush role:list`) para evitar colisiones. Crear y exportar los roles `distribuidor`, `cda_admin` y `cda_colaborador` (y conservar `administrator` sin alterar sus permisos actuales). `cda_admin` hereda los permisos de `cda_colaborador` más `manage own organization users`.
2. Entidad de contenido `rtm_cda` en `rtm_core` con los campos del spec (`name`, `nit`, `city`, `max_users` defecto 10, `credit_enabled`, `credit_limit` defecto 1.000.000 COP, `status`). Formularios, list builder y rutas en `/admin/rtm/cda`. Permiso `administer rtm_cda` (Distribuidor).
3. Comando Drush idempotente `rtm-core:sync-cdas-from-taxonomy` (opcional/bajo demanda) que lea los términos existentes del vocabulario `cdas` (si existen en la BD) y cree las entidades `rtm_cda` iniciales sin modificar la taxonomía `cdas`.
4. Campo base `cda_id` en `user` (`hook_entity_base_field_info`), obligatorio únicamente cuando el usuario tenga rol `cda_admin` o `cda_colaborador` (para no romper usuarios administradores o cuentas heredadas existentes sin CDA).
5. Constraint `OrganizationUserLimit` sobre `user`: cuenta usuarios ACTIVOS de la organización (los bloqueados no cuentan) y rechaza crear o desbloquear si se supera `max_users`. Aplica en formularios, API e importaciones.
6. Gestión de usuarios por el `cda_admin`:
   - Ruta `/organizacion/usuarios` (lista con contador "N de max_users usuarios") y `/organizacion/usuarios/nuevo` (form mode `org_register`).
   - Solo crea usuarios en su organización; solo puede asignar `cda_admin` o `cda_colaborador`; `cda_id` fijo.
   - Puede editar y bloquear usuarios de su organización; no puede eliminarlos; no puede bloquearse a sí mismo ni dejar la organización sin un `cda_admin` activo.
   - Acceso con `hook_user_access` comparando `cda_id`.
7. Servicio `rtm_core.organization_context` que devuelva el CDA del usuario actual.
8. Desactivar el registro público de usuarios (`user.settings:register = admin_only`), validando que los webforms anónimos actuales (`prodepem_solicitudes_rtm`) sigan accesibles.

Pruebas mínimas:
- Kernel: límite de 10 usuarios (el 11 falla; bloquear uno libera cupo; desbloquear con cupo lleno falla).
- Kernel: crear/editar un usuario `administrator` sin `cda_id` sigue siendo válido.
- Functional: `cda_admin` crea colaborador en su organización; no ve usuarios de otra (403); colaborador recibe 403 en `/organizacion/usuarios`; no se puede asignar el rol `distribuidor`.

Criterios de cierre: criterios de aceptación de la sección 10 relacionados con organizaciones y usuarios, en verde.

Commit sugerido: "feat(rtm_core): organizaciones CDA, roles y gestión de usuarios por organización"
```

---

## Etapa 2 — Tipos de solicitud y modos de pago

```text
Lee docs/spec-rtm-v2.md, secciones 2, 3 (Modos de pago) y 4 (`service_request_type`, `payment_mode`).

Objetivo: entidades de configuración que gobiernan los tipos de solicitud y los modos de pago, con permisos dinámicos y sin colisionar con el permiso legado `administer rtm solicitudes` ni las rutas `/admin/config/prodepem/rtm-admin/*`.

Tareas:
1. Config entity `service_request_type` (bundle de `service_request`): `id`, `label`, `allowed_payment_modes`, `rate_calculator` (id del plugin calculador, se usa en la etapa 3). Crear `rtm` y `soat` como config por defecto.
2. Config entity `payment_mode`: `id`, `label`, `online_charge`, `due_days`, `allows_batch`, `weight`. Crear `prepago` (online, 0 días), `pago_7_dias` (online, 7 días calendario, permite bloque) y `sin_metodo` (sin cobro en línea).
3. Permisos dinámicos vía `permission_callbacks`: `create service_request {bundle}` por cada tipo y `use payment mode {id}` por cada modo. Asignación inicial según la tabla de permisos de la sección 2 del spec v2.
4. Permisos estáticos de `rtm_core` en `rtm_core.permissions.yml` (`view own/any service_request`, `view own/any payment`, `pay service_request`, `register manual payment`, `cancel service_request`, `void payment`, `access rtm reports`, `access rtm dashboard`, `administer rtm settings`, `update service_request progress`, `administer service rates`). Mantener `administer rtm solicitudes` exclusivamente en `prodepem_solicitudes_rtm`.
5. Formulario de ajustes `/admin/config/rtm/settings` (ruta distinta a `/admin/config/prodepem/rtm-admin/general`): plazo de 7 días, bloqueo por vencidas (activo), expiración del link de pago (60 min).

Pruebas mínimas:
- Kernel: crear un `payment_mode` y un `service_request_type` nuevos genera sus permisos dinámicos.
- Unit/Kernel: los defaults (`rtm`, `soat`, `prepago`, `pago_7_dias`, `sin_metodo`) existen tras instalar.

Commit sugerido: "feat(rtm_core): tipos de solicitud, modos de pago y permisos dinámicos"
```

---

## Etapa 3 — Tarifario y calculadores de valor

```text
Lee docs/spec-rtm-v2.md, sección 4: Tarifario, Tarifa de SOAT: cálculo intercambiable, Tarifario SOAT simulado.

Objetivo: calcular el valor de cada solicitud desde tarifas con vigencia, con un calculador intercambiable por tipo de solicitud, respetando los catálogos legados existentes.

Tareas:
1. Taxonomía `vehicle_type` (nueva, sin tocar la taxonomía existente `tipos_de_vehiculos_para_soat`) con campos `code`, `applies_to` (`rtm`, `soat`, `ambos`) y `weight`.
2. Entidad `service_rate`: `request_type`, `vehicle_type`, `amount`, `valid_from`, `valid_to`, `source_file`. Índice único (`request_type`, `vehicle_type`, `valid_from`).
3. Entidad `soat_rate` con las columnas simuladas del spec v2: `code`, `category`, `service_type`, `cc_min`/`cc_max`, `age_min`/`age_max`, `passengers_min`/`max`, `tons_min`/`max`, `premium`, `adres_contribution`, `runt_fee`, `total`, `special_rate`, `valid_from`/`valid_to`.
4. Plugin type `RateCalculator` (atributo PHP de Drupal 11, manager, interfaz) con método `calculate(array $variables, \DateTimeInterface $date): RateResult` (`amount`, `source`, `reference`, `details`). Implementaciones:
   - `vehicle_type_table` (`service_rate`).
   - `soat_table` (`soat_rate`; antigüedad = año actual − modelo; exactamente una fila debe coincidir).
   - `soat_external_api`: solo esqueleto con la interfaz y un TODO; no implementar llamada real.
   - Excepción `NoRateFoundException` cuando no hay tarifa vigente.
5. Asignar `rtm` → `vehicle_type_table` y `soat` → `soat_table` en `service_request_type`.
6. Importador Excel en `/admin/config/rtm/tarifas/importar` usando `phpoffice/phpspreadsheet` (ya agregado en Etapa 0):
   - Plantillas descargables para `service_rate` y `soat_rate`.
   - Vista previa con altas, cambios y errores antes de confirmar; confirmación en batch.
   - Crea tipos de vehículo `vehicle_type` inexistentes.
   - Validaciones `soat_rate`: rangos sin solapes por categoría + servicio + vigencia, `total = premium + ADRES + RUNT`, cada categoría con al menos una fila.
7. Comando Drush idempotente `rtm-core:migrate-legacy-rates` (opcional/bajo demanda) para importar los términos actuales de `tipos_de_vehiculos_para_soat` y reglas vigentes en `field_reglas_de_cotizacion` (si existen en la BD) hacia `vehicle_type` y `service_rate`, sin alterar los nodos/taxonomías legados.
8. Permiso `administer service rates` (`administrator`; delegable a `distribuidor`).
9. Fixtures de ejemplo (CSV/XLSX) en `rtm_core/tests/fixtures` para desarrollo y pruebas, con valores ficticios.

Pruebas mínimas:
- Unit: cálculo `soat_table` por rangos (bordes de cilindraje y antigüedad), error si dos filas coinciden o ninguna.
- Kernel: con una tarifa vigente y otra futura, el cálculo usa la vigente hasta la fecha de inicio de la nueva.
- Kernel: el importador rechaza archivos con solapes o totales incorrectos.

Commit sugerido: "feat(rtm_core): tarifario con vigencias, calculadores intercambiables e importación Excel"
```

---

## Etapa 4 — Solicitudes de servicio

```text
Lee docs/spec-rtm-v2.md, secciones 3, 4 (`service_request` — campos) y 5 (Estados de la solicitud, Avance del servicio, Flujos A, B y C).

Objetivo: crear, ver y gestionar solicitudes RTM y SOAT con su valor congelado, su modo de pago y su ciclo de estados, respetando el alcance por organización y conviviendo con el webform legado `solicitud_de_revision_tecnico_me`.

Tareas:
1. Entidad `service_request` revisionable con bundles por `service_request_type` (`rtm`, `soat`) y TODOS los campos del spec v2, incluidos `rate_source`, `rate_reference`, `rate_details` (JSON), `scheduled_date` (solo `rtm`) y los campos SOAT (`policy_start_date`, `vehicle_use`, `soat_category`, `vehicle_cc`, `vehicle_model_year`, `passenger_capacity`, `tonnage`) solo en el bundle `soat`.
2. Consecutivo `request_number` (`RTM-AAAA-000123` / `SOAT-AAAA-000123`) seguro ante concurrencia (Lock API o tabla de secuencia transaccional).
3. Formulario de creación `/solicitudes/nueva/{tipo}`:
   - Solo muestra los modos de pago permitidos por el tipo Y por los permisos del usuario (validación también en servidor).
   - Muestra el valor por AJAX al elegir tipo de vehículo / variables SOAT, usando el calculador del bundle (no usar los endpoints legados `/ajax/get-valor-cotizacion` de `prodepem_solicitudes_rtm`).
   - Pago 7 días: valida cupo (`credit_limit` − saldo de solicitudes `por_pagar` y `vencida` de la organización ≥ valor) y bloquea si la organización tiene vencidas; ofrece Prepago como alternativa en el mensaje.
   - Congela `amount` y guarda `rate_*` al guardar. No hay pagos parciales.
4. Servicio `rtm_core.request_state_manager` con transiciones permitidas (sección 5) y evento `RequestStatusChangedEvent`. Estado inicial según el modo: `pendiente_pago`, `por_pagar` (con `due_date`) u `orden_generada`.
5. Avance manual: acciones "Marcar en proceso" y "Marcar finalizada" (`pagada` → `en_proceso` → `finalizada`) para el `distribuidor`, con nota opcional; solo `administrator` revierte una `finalizada`. Anulación por `distribuidor` (solo sin pagos aprobados).
6. Control de acceso:
   - `EntityAccessControlHandler` para `service_request`: `view own` (comparando `cda_id` del usuario con `cda_id` de la entidad) / `view any`.
   - `hook_query_TAG_alter` con tag `service_request_access` para que Views y consultas respeten el alcance sin filtros manuales.
7. Página de detalle con datos, desglose de tarifa (`rate_details`), estado, historial de revisiones y (placeholder) bloque de pagos asociados.
8. Confirmar que el webform legado `solicitud_de_revision_tecnico_me` y sus rutas en `prodepem_solicitudes_rtm` permanecen intactos hasta la transición acordada.

Pruebas mínimas:
- Functional: usuario sin permiso de un modo no lo ve; el envío forzado del valor también se rechaza en servidor.
- Functional: un CDA recibe 403 en la URL directa de una solicitud de otro CDA; dos colaboradores del mismo CDA ven las solicitudes del otro.
- Kernel: cupo de 1.000.000 con 800.000 pendientes rechaza 300.000 y acepta 200.000.
- Kernel: con una solicitud vencida no se puede crear otra a 7 días.
- Kernel: transiciones inválidas lanzan excepción.

Commit sugerido: "feat(rtm_core): solicitudes de servicio, cálculo de valor, estados y alcance por organización"
```

---

## Etapa 5 — Pagos, relación M:N y pagos manuales

```text
Lee docs/spec-rtm-v2.md, secciones 3 (Reglas comunes), 4 (`payment`, `payment_item`, `payment_transaction`) y 5 (Estados del pago, Flujos B y C, Concurrencia).

Objetivo: modelo de pagos con relación muchos a muchos con solicitudes, recálculo de saldos, pago por bloque, control de acceso de pagos y pagos manuales, todavía sin pasarela real.

Tareas:
1. Entidades `payment`, `payment_item` y `payment_transaction` con todos los campos del spec v2 (incluye `gateway_cost`, `net_amount` visibles solo para `distribuidor`; `void_reason`; estado `en_revision`).
2. Índice único (`payment_id`, `service_request_id`) en `payment_item`. `payment_item.amount` = `amount` completo de la solicitud (no editable).
3. Control de acceso de `payment`: `EntityAccessControlHandler` (`view own` por `cda_id` / `view any`) + `hook_query_TAG_alter` con tag `payment_access`.
4. Servicio `rtm_core.payment_builder`:
   - `createForRequests(array $requests, string $channel)`: valida mismo CDA, saldo > 0, ninguna con pago `en_proceso` ni `en_revision`; toma un lock (Lock API) por solicitud; crea `payment` + `payment_items`; `total_amount` = suma.
5. Al pasar un pago a `aprobado` (o salir de `aprobado` por anulación) se recalculan `paid_amount` y estado de cada solicitud asociada (`pagada` si `balance = 0`; si se anula vuelve a `por_pagar`/`vencida` según `due_date` o `orden_generada` si es `sin_metodo`) y se libera/reajusta el cupo.
6. Interfaz `PaymentGatewayInterface` en `rtm_core` con un gateway "fake" para desarrollo que aprueba/rechaza según configuración (se reemplaza en la etapa 6).
7. Pago de solicitudes:
   - Prepago: tras crear la solicitud, crea el pago y redirige al gateway.
   - `/solicitudes/por-pagar`: VBO "Pagar seleccionadas" crea un único pago por bloque.
8. Pagos manuales (`/pagos/manual`, permiso `register manual payment`): el `distribuidor` selecciona una o varias órdenes `sin_metodo`, adjunta soporte (`private://`) y aprueba. Incluir también la acción del `distribuidor` para resolver pagos en `en_revision` (aprobar o rechazar/anular con motivo).
9. Órdenes de pago y comprobantes en PDF con `entity_print` usando el motor `dompdf` ya instalado en el proyecto (sin romper los PDFs existentes de `AdminController` en `prodepem_solicitudes_rtm`).
10. Anular pago (`void payment`, solo `distribuidor`, con `void_reason` obligatorio).
11. Bloques de detalle: pagos de una solicitud y solicitudes de un pago (consulta vía `payment_item`).

Pruebas mínimas:
- Kernel: pago por bloque de 3 solicitudes; el pago lista las 3 y cada solicitud muestra el pago.
- Kernel: anular un pago aprobado devuelve las solicitudes a `por_pagar`/`vencida` y recalcula saldos.
- Kernel: dos creaciones de pago simultáneas sobre la misma solicitud: solo una prospera.
- Functional: un CDA recibe 403 al intentar acceder a un pago de otro CDA.
- Functional: no se puede editar el valor de una línea del pago.

Commit sugerido: "feat(rtm_core): pagos, relación M:N con solicitudes, pagos por bloque y manuales"
```

---

## Etapa 6 — Integración Refácil Pay API 2.0

```text
Lee docs/spec-rtm-v2.md, sección 6 completa (Ambientes y autenticación, Llamadas, Correspondencia de estados, Webhook y firma, Reglas, Certificación).

Objetivo: reemplazar el gateway fake por Refácil en QA, con autenticación, link de pago, retorno, webhook firmado y consulta de estado.

Tareas:
1. Módulo `rtm_refacil` con plugin `RefacilGateway` que implementa `PaymentGatewayInterface`. Usar estrictamente inyección de dependencias (`http_client`, `key.repository`, `lock`, `cache`/`state`, `logger.channel.rtm_refacil`) y NO el patrón legado de `\Drupal::` usado en `ConsultarClienteResource`.
2. Cliente HTTP (Guzzle inyectado) con:
   - Login `POST /auth/login` (`username`, `password` desde módulo `key`) → token Bearer cacheado 110 minutos, protegido con Lock API al renovar para respetar el límite de 5 logins/minuto por IP.
   - Ante 401/403: invalida caché, nuevo login y UN reintento; si vuelve a fallar, excepción y log de error (sin el token).
   - Token transaccional `POST /trx-token/generate` (`service=/cash-in/generate/payment-link/token`), uno por link.
   - `POST /cash-in/generate/payment-link/token` con `amount`, `reference1` (UUID del intento, ≤36), `expiresIn` (config, 60 min), `returnUrl` (`/pagos/{payment}/retorno`), `showSummary=false`, `webhookUrl`, `userMetadata` (`identifier`, `ip`, `urlCommerce`), `reference2.Label` (nombre, documento, descripción). Sin `brandId` (opcional; dejar campo de config vacío).
   - `POST /payment/status` y `POST /payment/customer-reference/status`.
3. Configuración `/admin/config/rtm/refacil`: ambiente (QA/prod con URLs base del spec), claves `key` para usuario, contraseña y `HASH_KEY`, `brandId` opcional, expiración del link.
4. Ruta de retorno `/pagos/{payment}/retorno`: consulta `/payment/status` antes de mostrar el resultado (requisito de Refácil con `showSummary=false`); nunca confía en parámetros de la URL.
5. Webhook `/api/refacil/webhook`:
   - Solo POST, sin sesión, sin caché, excluido de CSRF; responde 200 rápido y encola.
   - Verifica firma: HMAC-SHA1 hex de `"referenceId-resourceId-amount-updatedAt-HASH_KEY"` con `HASH_KEY` como clave; compara con `sign` en tiempo constante (`hash_equals`). Firma inválida → 403 y log.
   - Worker de cola: mapea `status` (2→`aprobado`, 1/9→`en_proceso`, 0/3→`rechazado`, 5→`expirado`), valida `realAmount == total_amount` (si no, `en_revision` + alerta), guarda `gateway_cost` (`cost`) y `net_amount` (`amount`), es idempotente (pago ya `aprobado` → registra y omite).
   - Guarda cada notificación en `payment_transaction` (requisito de certificación), sin datos sensibles.
6. Registrar el mismo webhook como webhook de respaldo vía `/user-webhooks` (comando drush `rtm-refacil:register-webhook`).
7. Comando drush `rtm-refacil:status {payment}` para soporte.

Pruebas mínimas (con respuestas simuladas, sin llamar a Refácil):
- Unit: verificación de firma con un vector conocido (válido e inválido).
- Kernel: renovación de token ante 401 con un solo reintento.
- Kernel: webhook repetido no duplica ni altera saldos; `realAmount` distinto deja `en_revision`.
- Kernel: mapeo de todos los `status`.
- Prueba manual documentada en QA: pago aprobado, rechazado y expirado.

Commit sugerido: "feat(rtm_refacil): integración Refácil Pay API 2.0 con webhook firmado"
```

---

## Etapa 7 — Procesos automáticos

```text
Lee docs/spec-rtm-v2.md, secciones 3 (Pago 7 días), 5 (Flujo B paso 5) y 6 (Reglas: cron de conciliación).

Objetivo: tareas programadas confiables para vencimientos, recordatorios y conciliación, sin interferir con el cron o acciones de `gestion_cobranzas` ni de `prodepem_solicitudes_rtm`.

Tareas (usar `hook_cron` + colas, o `ultimate_cron` si se requiere granularidad):
1. Diario: solicitudes `por_pagar` con `due_date` vencida → `vencida` (vía `rtm_core.request_state_manager`).
2. Diario: recordatorios a 2 días del vencimiento y el día del vencimiento (despachar eventos para la etapa 11, evitando envíos duplicados en el mismo día).
3. Cada 15 minutos: pagos `en_proceso` con más de 30 minutos → consultar `/payment/status` y aplicar el resultado con la misma lógica del webhook.
4. Pagos `pendiente`/`en_proceso` cuyo link expiró → `expirado` (liberando la solicitud si sigue con saldo para permitir reintento).
5. Todas las tareas idempotentes y con logs resumidos (contadores, no datos personales).

Pruebas mínimas:
- Kernel: una solicitud a 7 días creada el día D pasa a `vencida` el día D+8 (plazo calendario) y bloquea nuevas solicitudes a 7 días para la organización; al pagarla, se desbloquea.
- Kernel: la conciliación aplica un aprobado aunque el webhook nunca llegue.

Commit sugerido: "feat(rtm_core): vencimientos, recordatorios y conciliación programada"
```

---

## Etapa 8 — Menú, listados y vistas por rol

```text
Lee docs/spec-rtm-v2.md, secciones 7 y 8.

Objetivo: navegación por rol y los dos listados principales con filtros y exportación, sin alterar ni colisionar con las vistas existentes (`rtm_export`, `clientes_export`) ni con el menú administrativo actual `/admin/config/prodepem/rtm-admin`.

Tareas:
1. Menú `rtm-main` con los ítems de la tabla "Estructura del menú" (sección 7); visibilidad por acceso de ruta (no por rol). Barra lateral en escritorio, colapsable en móvil en `rtm_theme`. Evaluar cómo se asigna `rtm_theme` a las rutas de la plataforma RTM/SOAT sin romper los formularios webform públicos o el tema administrativo actual.
2. Vistas (config exportada) según la tabla "Vistas (Views) del sitio": `service_requests`, `service_requests_to_pay`, `payments`, `request_payments`, `payment_requests`, `rtm_cda_admin`, `cda_users`.
   - Una sola vista por listado; el alcance lo resuelve el query alter de acceso (tags `service_request_access` y `payment_access`).
   - Columnas y filtros expuestos exactamente como en la sección 8. Campos/filtros solo de `distribuidor` (CDA, usuario creador, costo Refácil, neto) ocultos con un plugin de acceso por permiso en el handler.
   - Columna "Pagos asociados" / "Solicitudes asociadas" agregada (lista de números enlazados), sin duplicar filas.
   - Paginación 50, orden por fecha descendente, Better Exposed Filters.
   - Exportación CSV y XLSX con los filtros aplicados (`views_data_export`, ya instalado).
3. Acciones VBO: Pagar seleccionadas (etapa 5), Marcar en proceso / finalizada (`distribuidor`), Anular (`distribuidor`).
4. Etiquetas de estado con color en ambos listados.

Pruebas mínimas:
- Functional: un CDA solo ve sus filas en `/solicitudes` y `/pagos` y no ve el filtro CDA; el distribuidor ve todo y filtra por CDA.
- Functional: la exportación XLSX respeta los filtros y el alcance.
- Functional: las rutas heredadas `/admin/config/prodepem/rtm-admin/reportes-equidad` y las vistas heredadas siguen respondiendo 200 para administradores.

Commit sugerido: "feat: menú por rol, listados de solicitudes y pagos con filtros y exportación"
```

---

## Etapa 9 — Tablero y reportes

```text
Lee docs/spec-rtm-v2.md, secciones 7 (`rtm_dashboard`, `rtm_reports`) y 8 (Reportes).

Objetivo: tablero `/panel` y los seis reportes en `/reportes` con alcance por rol, separados del módulo existente de reportes Equidad (`/admin/config/prodepem/rtm-admin/reportes-equidad`).

Tareas:
1. `/panel`: bloques con solicitudes por estado, por pagar, vencidas, recaudo del mes y cupo disponible ("Cupo disponible: $X de $Y") para roles CDA. Indicadores globales para el `distribuidor`.
2. Reportes en `/reportes`: Recaudo por período (bruto; para `distribuidor` también costo Refácil y neto), Cartera 7 días con antigüedad (0–7, 8–15, 16–30, >30), Solicitudes por tipo y estado, Órdenes sin método pendientes, Conciliación Refácil (pagos aprobados localmente vs. reportados en `payment_transaction`) y Ranking de CDAs. Los tres últimos solo `distribuidor`.
3. Gráficos con `charts`; tablas exportables.
4. Consultas agregadas eficientes (índices de la sección 10); nada de cargar entidades en bucle para totales.

Pruebas mínimas:
- Kernel: los totales de recaudo y cartera cuadran con un conjunto de datos de prueba conocido.
- Functional: un CDA no accede a los reportes exclusivos del distribuidor.

Commit sugerido: "feat: tablero y reportes por rol"
```

---

## Etapa 10 — Login profesional y redirección por rol

```text
Lee docs/spec-rtm-v2.md, sección 9 completa.

Objetivo: página de acceso con imagen profesional y redirección de bienvenida por rol, preservando el acceso administrativo de los usuarios actuales y sin afectar formularios públicos anónimos de Webform.

Tareas:
1. Verificar el estado de mantenimiento/compatibilidad de `betterlogin` con Drupal 11.2. Si funciona bien, usarlo como base y sobrescribir sus plantillas en `rtm_theme`. Si no, implementar el plan B del spec (plantillas `page--user--login.html.twig`, `page--user--password.html.twig`, `page--user--reset.html.twig` propias en `rtm_theme`) y reportarlo.
2. Diseño: dos columnas en escritorio (imagen/mensaje de marca + formulario), una columna en móvil; logo, colores y tipografía de la aseguradora (usar marcadores mientras llegan los assets finales). Contraste AA, foco visible, navegación por teclado.
3. Formulario: "Correo o usuario" y "Contraseña" con etiquetas visibles, mostrar contraseña, enlace de recuperación, mensajes en español que no revelen si el usuario existe. Login con correo.
4. Seguridad: flood control nativo, honeypot (o reCAPTCHA invisible) tras 3 intentos fallidos, `password_policy`, `tfa` opcional para `distribuidor`.
5. `login_redirect_per_role`: configurar la tabla de redirección del spec (`administrator` → `/admin/content`; `distribuidor`, `cda_admin` y `cda_colaborador` → `/panel`; logout → `/user/login`), con prioridades y respetando `?destination=`. Exportar la configuración.

Pruebas mínimas:
- Functional: cada rol aterriza en su URL tras el login; con `?destination=` se respeta el destino.
- Functional: tras N intentos fallidos se bloquea temporalmente.
- Functional: los formularios anónimos existentes (p. ej. `/seguro-educativo`, `/pago-seguro-educativo`) siguen siendo accesibles sin login.

Commit sugerido: "feat(rtm_theme): login profesional y redirección por rol"
```

---

## Etapa 11 — Notificaciones

```text
Lee docs/spec-rtm-v2.md, sección 10 (Notificaciones) y los eventos definidos en etapas 4, 5 y 7.

Objetivo: correos transaccionales con Symfony Mailer, garantizando la convivencia o migración controlada respecto a `drupal/smtp` que ya usa el sitio.

Tareas:
1. Auditar la configuración actual de `drupal/smtp` y los envíos de correo existentes en los Webforms de `prodepem_solicitudes_rtm` antes de activar `symfony_mailer` como transport por defecto. Definir configuración compartida o migración equivalente de credenciales SMTP (idealmente vía `key`/variables de entorno) para no romper correos existentes.
2. Suscriptores a `RequestStatusChangedEvent` y a eventos de pago/recordatorio.
3. Plantillas (Twig, con marca) para: solicitud creada, pago aprobado, pago rechazado/expirado, recordatorio de vencimiento (2 días antes y el día), solicitud vencida, avance a `en_proceso` / `finalizada`, alerta al `distribuidor` por pago `en_revision`.
4. Destinatarios: usuario creador y `cda_admin` de la organización; `distribuidor` para alertas.
5. Envío por cola; reintentos ante fallo del servidor de correo.

Pruebas mínimas:
- Kernel: cada evento genera el correo correcto al destinatario correcto (usar el colector de correos de pruebas).
- Kernel/Functional: un envío de correo estándar de Drupal/Webform sigue despachándose sin errores de transporte.

Commit sugerido: "feat(rtm_core): notificaciones por correo"
```

---

## Etapa 12 — Endurecimiento, pruebas end-to-end, no regresión y certificación

```text
Lee docs/spec-rtm-v2.md, sección 10 completa y sección 6 (Certificación con Refácil).

Objetivo: dejar la plataforma lista para producción sobre el sitio existente y para el proceso de certificación de Refácil.

Tareas:
1. Recorrer TODOS los criterios de aceptación de la sección 10 del spec v2 (incluyendo los de no regresión sobre `prodepem_solicitudes_rtm` y `gestion_cobranzas`) y asegurar que cada uno tiene una prueba automatizada (o prueba manual documentada si no es automatizable). Entregar tabla criterio → prueba → estado.
2. Rendimiento: generar 100.000 solicitudes `service_request` de prueba (comando drush) y verificar que los listados con filtros respondan en < 2 s; agregar índices SQL si hace falta.
3. Seguridad: revisar que ningún log contenga tokens, `HASH_KEY` ni datos personales completos; HTTPS obligatorio; archivos de soporte en `private/`; permisos revisados con una matriz rol × ruta.
4. Auditoría: registro de cambios de estado (quién, cuándo, antes/después) consultable por el `distribuidor`.
5. Checklist de certificación Refácil: login, consulta, venta, errores 400/401/403/404/500, renovación de token bajo concurrencia, consultas de transacción, idempotencia, HTTPS y tokens fuera de logs. Preparar evidencias (capturas, logs saneados) por ítem.
6. Runbook de despliegue sobre ambiente existente (QA/Producción): variables de entorno, `drush updb`, `drush cim`, ejecución única/opcional de migración de catálogos (`cdas`, `tipos_de_vehiculos_para_soat`), cron, colas, `drush cr` y procedimiento de soporte para pagos `en_revision`.

Criterios de cierre: suite completa en verde, tabla de criterios de aceptación al 100 % y paquete de evidencias para Refácil.

Commit sugerido: "chore: endurecimiento, pruebas E2E, no regresión y preparación de certificación Refácil"
```

---

## Pendiente que afecta a las etapas

- **Columnas reales del tarifario SOAT**: hoy están simuladas (etapa 3). Cuando se definan, usa este prompt:

```text
Lee docs/spec-rtm-v2.md (Tarifario SOAT simulado) y el archivo de tarifario real adjunto. Compara sus columnas con `soat_rate`: agrega las columnas nuevas como campos, ajusta el calculador `soat_table` y el importador, y actualiza las variables del formulario SOAT (`service_request` bundle `soat`). No cambies la interfaz `RateCalculator`. Agrega pruebas con filas reales del archivo y actualiza `docs/spec-rtm-v2.md`.
```
