# Spec RTM – Gestión de solicitudes de servicio y pagos (Drupal) — v2

Última actualización: 2026-12-01  
Versión base histórica: [`docs/spec-rtm.md`](spec-rtm.md)  
Motivo de la v2: Alinear la especificación con el proyecto existente (`prodepem_rtm` en Drupal 11.2.8 / Lando), definir la convivencia y transición respecto a los módulos actuales (`prodepem_solicitudes_rtm` y `gestion_cobranzas`) y corregir inconsistencias menores de campos, permisos y estados detectadas en la v1.

---

## 1. Contexto, objetivo y alcance

La herramienta permite a los clientes de la aseguradora registrar solicitudes de servicio PRODEPEM (RTM y SOAT) y cobrarlas en la misma plataforma, en línea con Refácil o por órdenes de pago. Alrededor de solicitudes y pagos se ofrecen listados y reportes cuyo alcance de datos depende del rol del usuario.

**Objetivos**

- Centralizar el registro de solicitudes RTM y SOAT con trazabilidad completa (quién, cuándo, para qué vehículo, en qué estado).
- Cobrar los servicios con tres modos de pago: Prepago, Pago 7 días y Sin método de pago.
- Relacionar pagos y solicitudes en una relación muchos a muchos, para soportar pagos individuales y por bloques.
- Dar a cada rol listados, filtros y reportes limitados a los datos que le corresponden.
- Modernizar la pantalla de acceso (login) con imagen profesional.

**Glosario**

| Término | Significado |
| --- | --- |
| RTM | Revisión Técnico-Mecánica (y de emisiones contaminantes) del vehículo |
| SOAT | Seguro Obligatorio de Accidentes de Tránsito |
| PRODEPEM | Línea de servicios de la aseguradora que agrupa RTM y SOAT |
| CDA | Centro de Diagnóstico Automotor; usuario que solicita servicios para sus propios clientes |
| Distribuidor | Usuario con visibilidad sobre toda la base de solicitudes y pagos |
| Refácil | Pasarela de pago en línea usada para el cobro inmediato |

**Fuera de alcance (fase 1)**: conciliación contable con el ERP, facturación electrónica ante la DIAN (confirmado: no se requiere en esta fase) y app móvil nativa. Se dejan puntos de integración previstos.

### 1.1 Estado actual del proyecto y estrategia de convivencia (brownfield)

Este desarrollo **no parte de un Drupal vacío**: se construye sobre el repositorio existente `prodepem_rtm` (Drupal `11.2.8`, PHP `8.3`, Drush `13.6`, entorno local Lando con MySQL `8.0`).

Actualmente existen en producción/desarrollo los siguientes activos que **deben seguir operando sin regresiones**:

| Componente existente | Ubicación / detalle real | Relación con el nuevo alcance |
| --- | --- | --- |
| Módulo `prodepem_solicitudes_rtm` | `web/modules/prodepem_solicitudes_rtm` | Contiene los webforms actuales (`solicitud_de_revision_tecnico_me`, `formulario_touch`, `formulario_equidad_seguros`, `formulario_equidad_seguros_prode`, `formulario_seguro_educativo`, `formulario_pago_seguro_educativo`), reportes Equidad (`/admin/config/prodepem/rtm-admin/reportes-equidad/*`), generación de PDFs con `dompdf/dompdf`, AJAX (`/ajax/*`) y REST (`/api/rtm/resource`, `/api/rtm/consultar-cliente` con SoftSeguros). |
| Módulo `gestion_cobranzas` | `web/modules/custom/gestion_cobranzas` | Módulo independiente de cobranzas (`CobranzaCuotaVencida`, `CobranzasResource`). Debe permanecer intacto. |
| Taxonomías existentes | `cdas`, `tipos_de_vehiculos_para_soat`, `metodos_de_pago`, `entidades_convenio` | Usadas por `AjaxController` y `AdminController` en `prodepem_solicitudes_rtm`. Pueden usarse como fuente de migración/siembra inicial hacia `rtm_cda` y `vehicle_type`, sin eliminar ni alterar sus vocabularios mientras conviva el flujo Webform heredado. |
| Nodos/Paragraphs heredados de cotización | `field_reglas_de_cotizacion`, `field_puntos_de_venta`, `field_qr`, `field_cuentas_bancarias`, `field_enlace_bre`, `field_convenios` | Usados por `/ajax/get-valor-cotizacion` y `/ajax/get-datos-metodo-pago`. Se conservan intactos mientras exista `solicitud_de_revision_tecnico_me`. |
| Vistas y rutas heredadas | `/admin/config/prodepem/rtm-admin/*`, `view.rtm_export.rest_export_rtm_csv`, `view.clientes_export.page_clientes_export` | Las rutas nuevas (`/panel`, `/solicitudes`, `/pagos`, `/reportes`, `/admin/rtm/*`, `/admin/config/rtm/*`, `/organizacion/usuarios`) usan prefijos distintos para evitar colisiones. |
| Paquetes ya instalados en `composer.json` | `dompdf/dompdf` (`^3.1`), `drupal/views_data_export` (`^1.8`), `drupal/smtp` (`^1.4`), `drupal/webform` (`^6.3@beta`), `drupal/webform_views` (`^5.5`), `drupal/paragraphs` (`^1.20`), `drupal/restui` (`^1.22`), `phpoffice/phpword` (`^1.4`) | Se reutilizan `views_data_export` y `dompdf/dompdf`. Falta agregar `phpoffice/phpspreadsheet`, `views_bulk_operations`, `better_exposed_filters`, `charts`, `key`, `config_split`, `login_redirect_per_role`, `betterlogin` (o plan B), `honeypot`, `password_policy`, `tfa`, `flood_control`, `symfony_mailer` (evaluando convivencia con `smtp`) y `entity_print` (si se usa sobre `dompdf`). |
| Directorio privado | `private/` en la raíz del proyecto (fuera de `web/`) | Ya existe en el repositorio; solo verificar su configuración en `settings.php` (`file_private_path`). |

**Regla de oro de convivencia**:
- Los nuevos desarrollos viven exclusivamente en `web/modules/custom/rtm_core`, `web/modules/custom/rtm_refacil` y `web/themes/custom/rtm_theme`.
- No se modifica ni elimina código de `prodepem_solicitudes_rtm` ni de `gestion_cobranzas` salvo que se acuerde explícitamente un punto de transición (por ejemplo, redirigir el enlace del webform `solicitud_de_revision_tecnico_me` al nuevo formulario `/solicitudes/nueva/rtm` una vez certificada la Fase 1).
- El permiso legado `administer rtm solicitudes` sigue gobernando `/admin/config/prodepem/rtm-admin/*` y los reportes Equidad; los nuevos permisos de `rtm_core` gobiernan la nueva plataforma RTM/SOAT.

---

## 2. Roles y permisos

Se definen cuatro roles principales; CDA (`cda_admin` y `cda_colaborador`) y Distribuidor (`distribuidor`) son los roles de negocio y el modo de pago se controla con permisos independientes, asignables a cualquier rol o usuario.

| Rol (machine name) | Quién es | Alcance de datos | Puede crear solicitudes | Gestiona pagos |
| --- | --- | --- | --- | --- |
| `administrator` | Equipo TI | Todo | Sí | Sí, incluida configuración de pasarela |
| `distribuidor` | Aseguradora / canal mayorista | Toda la base | Sí | Ve todos los pagos; registra pagos manuales y anula |
| `cda_admin` | Administrador de organización CDA | Solo lo propio (solicitudes y pagos de su entidad) + usuarios de su CDA | Sí | Paga sus solicitudes |
| `cda_colaborador` | Colaborador de organización CDA | Solo lo propio (solicitudes y pagos de su entidad) | Sí | Paga sus solicitudes |
| `authenticated` | Usuario registrado sin rol de negocio | Nada | No | No |

**Alcance "propio" = organización CDA**: todos los usuarios de un CDA ven las solicitudes y pagos de su organización, sin importar quién los creó. El filtro de acceso compara el `cda_id` del registro con el `cda_id` del usuario actual.

### Organizaciones y roles dentro de la organización

El rol CDA se divide en dos roles Drupal: **Administrador de organización** (`cda_admin`) y **Colaborador de organización** (`cda_colaborador`). Ambos operan solo sobre su organización; el administrador tiene todo lo del colaborador más la gestión de usuarios de su organización.

| Rol de organización | Solicitudes, pagos y reportes | Usuarios de su organización |
| --- | --- | --- |
| Administrador (`cda_admin`) | Igual que el colaborador | Crea, edita y bloquea usuarios; asigna rol de administrador o colaborador |
| Colaborador (`cda_colaborador`) | Crea solicitudes, paga y ve listados y reportes de su organización | Solo su propia cuenta |

**Reglas de gestión de usuarios**

- **Límite por organización**: cada `rtm_cda` tiene `max_users`, por defecto **10**. Cuentan los usuarios activos de la organización, incluidos los administradores; los bloqueados no cuentan (confirmado).
- Al llegar al límite, el botón *Nuevo usuario* se deshabilita y el listado muestra el contador ("10 de 10 usuarios"). La regla se valida con un constraint `OrganizationUserLimit` sobre la entidad `user`, así aplica también a desbloqueos, importaciones y API, no solo al formulario.
- Solo el Distribuidor (o el admin del sitio) cambia `max_users` de una organización.
- El administrador de organización solo crea usuarios en su propia organización y solo puede asignar `cda_admin` o `cda_colaborador`: el campo organización queda fijo y no ve otros roles.
- No puede bloquearse a sí mismo ni dejar la organización sin al menos un administrador activo.
- Los usuarios no se eliminan, solo se bloquean, para conservar la trazabilidad de solicitudes y pagos.
- El Distribuidor crea la organización y su primer administrador.

**Implementación**: campo base `cda_id` en `user` (vía `hook_entity_base_field_info()`), obligatorio para los roles `cda_admin` y `cda_colaborador` (validado con constraint condicional según rol para no afectar cuentas administrativas/legadas existentes). El acceso del administrador de organización a otros usuarios se resuelve en `hook_user_access()` comparando `cda_id`. La creación usa un formulario propio en `/organizacion/usuarios/nuevo` (form mode `org_register`) en lugar de `/admin/people/create`.

### Permisos custom (módulo `rtm_core`)

| Permiso | Descripción | `cda_colaborador` | `cda_admin` | `distribuidor` | `administrator` |
| --- | --- | --- | --- | --- | --- |
| `create service_request rtm` | Crear solicitudes RTM | Sí | Sí | Sí | Sí |
| `create service_request soat` | Crear solicitudes SOAT | Sí | Sí | Sí | Sí |
| `use payment mode prepago` | Crear solicitudes en modo Prepago (Refácil inmediato) | Por defecto | Por defecto | Opcional | Sí |
| `use payment mode pago_7_dias` | Crear solicitudes a crédito 7 días | Por usuario aprobado | Por usuario aprobado | Opcional | Sí |
| `use payment mode sin_metodo` | Generar órdenes sin cobro en línea | No | No | Sí | Sí |
| `view own service_request` / `view own payment` | Ver lo propio (alcance CDA) | Sí | Sí | Sí | Sí |
| `view any service_request` / `view any payment` | Ver toda la base | No | No | Sí | Sí |
| `pay service_request` | Iniciar pagos en línea individuales o por bloque | Sí | Sí | Sí | Sí |
| `register manual payment` | Registrar pago manual (consignación, efectivo) | No | No | Sí | Sí |
| `cancel service_request` / `void payment` | Anular solicitud o pago | No | No | Sí | Sí |
| `update service_request progress` | Avanzar solicitud `pagada` → `en_proceso` → `finalizada` | No | No | Sí | Sí |
| `access rtm dashboard` | Acceso al tablero `/panel` | Sí | Sí | Sí | Sí |
| `access rtm reports` | Acceso a reportes `/reportes` | Sí (propios) | Sí (propios) | Sí (globales) | Sí |
| `administer rtm_cda` | Gestionar organizaciones CDA | No | No | Sí | Sí |
| `manage own organization users` | Gestionar usuarios de su propio CDA | No | Sí | No (usa `/admin/rtm/cda`) | Sí |
| `administer service rates` | Importar y administrar tarifario RTM/SOAT | No | No | Delegable (opcional) | Sí |
| `administer rtm settings` | Configurar pasarela, plazos y ajustes globales | No | No | No | Sí |

Los permisos `create service_request *` y `use payment mode *` se generan dinámicamente (callback `permission_callbacks` en `rtm_core.permissions.yml`), de modo que un tipo o modo nuevo crea su permiso automáticamente. El acceso a nivel de fila se implementa con un `EntityAccessControlHandler` propio para `service_request` y para `payment`, más `hook_query_TAG_alter()` (tags `service_request_access` y `payment_access`) para que Views respete el alcance sin filtros manuales.

---

## 3. Modos de pago

El modo de pago es un atributo obligatorio de cada solicitud (`payment_mode`), se fija al crearla y no cambia después; el usuario solo ve en el formulario los modos para los que tiene permiso.

| Modo (clave) | Cuándo se paga | Agrupación | Estado inicial de la solicitud | Bloqueo / control |
| --- | --- | --- | --- | --- |
| Prepago (`prepago`) | En el mismo momento de la solicitud, por Refácil | Individual (o el carrito de la sesión) | `pendiente_pago`; pasa a `pagada` al confirmar Refácil | La solicitud no se procesa hasta que el pago queda aprobado |
| Pago 7 días (`pago_7_dias`) | Hasta 7 días calendario después de creada | Individual o por bloque (varias solicitudes en un pago) | `por_pagar` con `due_date` = creación + 7 días | Al vencer pasa a `vencida`; sin recargo. Mientras la organización tenga alguna solicitud vencida, ninguno de sus usuarios puede crear solicitudes a 7 días; el bloqueo se levanta al pagarlas |
| Sin método de pago (`sin_metodo`) | Fuera de línea (consignación, convenio) | Una orden de pago por solicitud o por lote | `orden_generada` | El Distribuidor registra el pago manual y lo concilia |

**Reglas comunes**

- El valor de la solicitud se calcula con la tarifa vigente según tipo de servicio y tipo de vehículo / variables SOAT (`RateCalculator`) y queda congelado en la solicitud (`amount`).
- Un pago por bloque solo puede incluir solicitudes del mismo titular (CDA) y con saldo pendiente.
- No se admiten pagos parciales: cada solicitud se paga por su valor completo, sola o dentro de un bloque. Un pago por bloque incluye solicitudes enteras, nunca fracciones.
- El plazo de 7 días y el comportamiento al vencer son parámetros en `/admin/config/rtm/settings`.
- **Cupo de crédito 7 días por organización**: cada CDA tiene un cupo máximo (`credit_limit`), por defecto **1.000.000 COP**, que el Distribuidor ajusta por organización. El cupo usado es la suma del saldo de las solicitudes a 7 días de la organización en estado `por_pagar` o `vencida`. Una solicitud nueva a 7 días solo se acepta si cupo usado + valor de la solicitud ≤ cupo; si no, el formulario lo indica y ofrece Prepago. Al aprobarse un pago, el cupo se libera de inmediato. El formulario y el tablero muestran el cupo disponible (p. ej. "Cupo disponible: $350.000 de $1.000.000").

---

## 4. Modelo de datos (entidades custom de Drupal)

El modelo se apoya en entidades propias del módulo `rtm_core`: tres de contenido principales (`service_request`, `payment`, `payment_item`), entidades de soporte/tarifario (`rtm_cda`, `payment_transaction`, `service_rate`, `soat_rate`) y dos de configuración (`service_request_type`, `payment_mode`), más la taxonomía `vehicle_type`. La relación muchos a muchos entre pagos y solicitudes se resuelve con la entidad puente `payment_item`, que guarda el valor aplicado a cada solicitud.

**Por qué una entidad puente y no un campo multivalor**: un `entity_reference` múltiple en `payment` no puede guardar cuánto del pago se aplicó a cada solicitud, ni permite consultar fácilmente desde la solicitud sus pagos. `payment_item` resuelve ambos casos y Views lo usa como relación en los dos sentidos.

```mermaid
erDiagram
    service_request_type ||--o{ service_request : "bundle"
    payment_mode ||--o{ service_request : "modo de pago"
    rtm_cda ||--o{ service_request : "cda_id"
    rtm_cda ||--o{ payment : "cda_id"
    rtm_cda ||--o{ user : "cda_id"
    service_request ||--o{ payment_item : "N:1"
    payment ||--o{ payment_item : "N:1"
    payment ||--o{ payment_transaction : "log Refácil"
```

Solicitud y pago nunca se referencian directamente: cada `payment_item` une un pago con una solicitud, y ambos apuntan al CDA que define el alcance de datos.

### Resumen de entidades

| Entidad | Tipo | Bundles | Propósito |
| --- | --- | --- | --- |
| `rtm_cda` | Contenido | — | Organización CDA (NIT, razón social, usuarios asociados, cupo 7 días) |
| `service_request` | Contenido, revisionable | `rtm`, `soat` (definidos por `service_request_type`) | Solicitud de servicio con datos del vehículo, titular y trazabilidad de tarifa |
| `payment` | Contenido | — | Cobro: en línea (Refácil), manual u orden de pago |
| `payment_item` | Contenido | — | Puente M:N pago ↔ solicitud con valor aplicado |
| `payment_transaction` | Contenido (log) | — | Cada intercambio con Refácil: creación, redirección, webhook, consulta |
| `service_rate` | Contenido | — | Tarifas vigentes por tipo de servicio y tipo de vehículo |
| `soat_rate` | Contenido | — | Tarifario SOAT por rangos y vigencias |
| `service_request_type` | Configuración (bundle) | — | RTM, SOAT; modos de pago permitidos y plugin `rate_calculator` |
| `payment_mode` | Configuración | — | Prepago, Pago 7 días, Sin método; plazo en días y si cobra en línea |

### `service_request` — campos

| Campo | Tipo Drupal | Obligatorio | Notas |
| --- | --- | --- | --- |
| `id`, `uuid`, `type` (bundle) | integer, uuid, entity\_reference a `service_request_type` | Sí | Base fields |
| `request_number` | string (20) | Sí | Consecutivo legible (`RTM-AAAA-000123` / `SOAT-AAAA-000123`); índice único |
| `uid` | entity\_reference a `user` | Sí | Usuario que crea (`EntityOwnerTrait`) |
| `cda_id` | entity\_reference a `rtm_cda` | Sí | Define el alcance "propio" |
| `payment_mode` | entity\_reference a `payment_mode` | Sí | Fijo tras crear |
| `status` | list\_string | Sí | Ver ciclo de estados en sección 5 |
| `amount` | decimal (12,2) | Sí | Valor congelado al crear (COP) |
| `paid_amount` | decimal (12,2) | Sí | Suma de `payment_item` con pago `aprobado`; se recalcula al aprobar/anular pago |
| `balance` | decimal computado | — | `amount` − `paid_amount` |
| `rate_source` | string (64) | Sí | Id del plugin `RateCalculator` usado |
| `rate_reference` | string (64) | No | Id de la fila de tarifa (`service_rate`/`soat_rate`) o cotización externa |
| `rate_details` | string\_long (JSON) | No | Variables de entrada y desglose devuelto por el calculador |
| `due_date` | datetime | Solo 7 días | Creación + plazo del modo |
| `vehicle_plate` | string (6) | Sí | Mayúsculas, validación de formato de placa |
| `vehicle_class` | entity\_reference a taxonomía `vehicle_type` | Sí (RTM) / Opcional (SOAT según tarifario) | Tipo de vehículo del tarifario; define la tarifa RTM |
| `holder_doc_type`, `holder_doc_number`, `holder_name` | list\_string, string, string | Sí | Propietario o tomador |
| `holder_email`, `holder_phone` | email, telephone | Sí | Notificaciones |
| `scheduled_date` | datetime | Solo bundle `rtm` | Fecha programada de revisión |
| `policy_start_date`, `vehicle_use` | datetime, list\_string | Solo bundle `soat` | Inicio de vigencia y servicio (`particular` / `publico`) |
| `soat_category` | list\_string | Solo bundle `soat` | Categoría del tarifario SOAT |
| `vehicle_cc` | integer | Condicional bundle `soat` | Cilindraje en c.c. |
| `vehicle_model_year` | integer | Solo bundle `soat` | Año del modelo para calcular antigüedad |
| `passenger_capacity` | integer | Condicional bundle `soat` | Capacidad de pasajeros (categorías aplicables) |
| `tonnage` | decimal (6,2) | Condicional bundle `soat` | Capacidad en toneladas (categorías carga/mixto) |
| `notes` | text\_long | No | Observaciones |
| `created`, `changed` | created, changed | Sí | Base fields |

### `payment` — campos

| Campo | Tipo Drupal | Notas |
| --- | --- | --- |
| `payment_number` | string (20) | Consecutivo, p. ej. `PAG-2026-000045`; índice único |
| `uid`, `cda_id` | entity\_reference | Quién paga y a qué CDA pertenece |
| `channel` | list\_string | `refacil`, `manual`, `orden_pago` |
| `status` | list\_string | `pendiente`, `en_proceso`, `aprobado`, `rechazado`, `expirado`, `en_revision`, `anulado` |
| `total_amount`, `currency` | decimal (12,2), string (3) | Suma de sus `payment_item`; moneda `COP` |
| `gateway_reference` | string | Referencia enviada a Refácil (`reference1` UUID ≤36 chars, única, idempotencia) |
| `gateway_transaction_id` | string | Id devuelto por Refácil (`data.reference`) |
| `payment_url` | link | URL de pago de Refácil (si aplica) |
| `paid_at` | datetime | Fecha de aprobación |
| `support_file` | file (`private://`) | Soporte de consignación en pagos manuales |
| `void_reason` | string\_long | Motivo obligatorio al anular un pago |
| `gateway_cost`, `net_amount` | decimal (12,2) | Costo cobrado por Refácil y valor neto recibido; el costo lo asume la distribuidora. Visibles solo para el Distribuidor |
| `created`, `changed` | created, changed | Base fields |

### `payment_item` — campos

| Campo | Tipo Drupal | Notas |
| --- | --- | --- |
| `payment_id` | entity\_reference a `payment` | Obligatorio |
| `service_request_id` | entity\_reference a `service_request` | Obligatorio; índice compuesto único (`payment_id`, `service_request_id`) |
| `amount` | decimal (12,2) | Siempre igual al valor de la solicitud (no hay pagos parciales); se guarda para auditoría y para sumar el total del pago |

### `payment_transaction`, `rtm_cda` y configuración

- `payment_transaction`: `payment_id`, `operation` (`create`, `webhook`, `query`, `void`), `request_payload` y `response_payload` (JSON, sin datos sensibles), `gateway_status`, `http_code`, `created`. Solo lectura desde la UI.
- `rtm_cda`: `name`, `nit`, `city`, `max_users` (integer, por defecto 10), `credit_enabled` (boolean), `credit_limit` (decimal, por defecto 1.000.000 COP, editable por organización), `status`.
- `service_request_type`: `id`, `label`, `allowed_payment_modes`, `rate_calculator` (id del plugin `RateCalculator`).
- `payment_mode`: `id`, `label`, `online_charge` (boolean), `due_days` (integer), `allows_batch` (boolean), `weight`.
- `user` (extensión de la entidad del core): campo base `cda_id` (entity\_reference a `rtm_cda`). La pertenencia vive en el usuario, no en el CDA, para que cada usuario tenga una sola organización y el conteo de `max_users` sea una consulta simple.

### Tarifario

Las tarifas dependen del tipo de servicio (RTM o SOAT) y del tipo de vehículo, y se cargan desde el tarifario en Excel. Se modelan con una taxonomía para los tipos de vehículo y entidades con vigencias para los valores.

| Elemento | Tipo Drupal | Campos | Uso |
| --- | --- | --- | --- |
| `vehicle_type` | Taxonomía | `name`, `code` (código del Excel), `applies_to` (RTM, SOAT o ambos), `weight` | Lista de tipos de vehículo del formulario de solicitud |
| `service_rate` | Entidad de contenido | `request_type` (rtm/soat), `vehicle_type` (referencia al término), `amount` (decimal, COP), `valid_from`, `valid_to`, `source_file` | Valor vigente por servicio y tipo de vehículo; índice único (`request_type`, `vehicle_type`, `valid_from`) |

**Por qué no solo taxonomía o configuración**: el tarifario cambia cada año. Con vigencias se puede cargar el nuevo con anticipación y conservar el histórico. Si fuera configuración, viajaría con el código (config sync) y cambiar un precio exigiría un despliegue.

**Relación con datos existentes**: el sitio actual ya tiene el vocabulario `tipos_de_vehiculos_para_soat` y reglas de cotización en nodos (`field_reglas_de_cotizacion`). Se proveerá un comando Drush de migración/siembra opcional para copiar los términos actuales a `vehicle_type` y sus montos vigentes a `service_rate` sin afectar los formularios legados.

- **Importación**: `/admin/config/rtm/tarifas/importar` recibe el `.xlsx` (`phpoffice/phpspreadsheet`). Antes de confirmar muestra una vista previa con tarifas nuevas, cambios y errores. Crea los tipos de vehículo que no existan y registra las tarifas con la fecha de vigencia elegida. Se ofrece una plantilla descargable con columnas: tipo de servicio, código de tipo de vehículo, nombre, valor y vigente desde (y plantilla específica para `soat_rate`).
- **Cálculo**: al crear la solicitud se busca la tarifa vigente para su tipo de servicio y variables del vehículo, y el valor queda congelado en `amount`. Si no hay tarifa vigente, la solicitud no se puede crear y se muestra un mensaje claro.
- El formulario muestra el valor apenas el usuario elige el tipo de vehículo o variables SOAT (AJAX).
- Permiso `administer service rates`: administrador del sitio, delegable al Distribuidor.

#### Tarifa de SOAT: cálculo intercambiable

El SOAT depende de más variables que el tipo de vehículo. En la fase 1 se cobra con un tarifario interno, importado desde Excel; más adelante podría reemplazarse por un API externo. Por eso el cálculo del valor se aísla detrás de una interfaz (`RateCalculator`) y cada tipo de solicitud elige su calculador en la configuración (`service_request_type.rate_calculator`).

| Calculador (plugin `RateCalculator`) | Fuente | Se usa para |
| --- | --- | --- |
| `vehicle_type_table` | `service_rate` por tipo de vehículo | RTM; y SOAT en la fase 1 si el tarifario interno solo distingue tipo de vehículo |
| `soat_table` | Tarifario SOAT completo, importado desde Excel a una entidad `soat_rate` con las columnas que traiga | SOAT en la fase 1 si el tarifario interno trae más variables |
| `soat_external_api` | API externo de cotización | Fase posterior: SOAT si se decide integrar un proveedor (esqueleto inicial en Etapa 3) |

- **Trazabilidad del valor**: la solicitud guarda `rate_source` (calculador usado), `rate_reference` (id de la tarifa o de la cotización externa) y `rate_details` (JSON con las variables y la respuesta). Así se puede explicar cualquier valor cobrado.
- **API externo**: la cotización se pide al elegir las variables en el formulario, con un tiempo de espera corto (p. ej. 5 s). Si el API no responde, la solicitud no se crea y se muestra un mensaje; nunca se cobra un valor estimado.
- **Opción a evaluar**: el Commerce API de Refácil ya incluye venta de SOAT. La venta usa la placa como número de servicio y devuelve la URL del PDF de la póliza. Conviene revisar con Refácil si ofrece cotización de SOAT, porque se reutilizaría la misma integración.

#### Tarifario SOAT simulado (`soat_rate`)

El tarifario interno de SOAT tendrá más columnas que el tipo de vehículo, pero aún no están definidas. Mientras tanto se simulan con la estructura de las tarifas oficiales, que se fijan por categoría, cilindraje, antigüedad, capacidad y servicio. Cada fila es un rango; el sistema elige la única fila que coincide con los datos del vehículo. Referencias: [tarifas SOAT 2026, Previsora](https://www.previsora.gov.co/documents/d/guest/tarifas-soat-2026-secciones-ajust) y [Superfinanciera](https://www.superfinanciera.gov.co/publicaciones/10115953/superfinanciera-divulga-las-tarifas-maximas-del-soat-para-2026/).

| Columna | Tipo | Ejemplo / valores | Uso |
| --- | --- | --- | --- |
| `code` | string | Código de tarifa de la tabla oficial | Identifica la fila; se guarda en la solicitud |
| `category` | list\_string | Ciclomotor, motos, camperos y camionetas, carga o mixto, autos familiares, vehículos de 6 o más pasajeros, autos de negocios y taxis, servicio público urbano, servicio público intermunicipal, oficiales y especiales | Agrupador principal |
| `service_type` | list\_string | Particular, público | Distingue, por ejemplo, auto familiar de taxi |
| `cc_min`, `cc_max` | integer | Motos: <100, 100–200, >200 c.c.; autos: <1.500, 1.500–2.500, >2.500 c.c. | Rango de cilindraje (vacío = no aplica o sin límite) |
| `age_min`, `age_max` | integer (años) | 0–9, 10 o más | Antigüedad = año actual − modelo |
| `passengers_min`, `passengers_max` | integer | Menos de 10, 10 o más | Buses, busetas, microbuses |
| `tons_min`, `tons_max` | decimal | Menos de 5, 5–15, más de 15 toneladas | Carga o mixto |
| `premium` | decimal (COP) | Tarifa máxima (prima) | Valor del seguro |
| `adres_contribution` | decimal (COP) | Contribución ADRES | Componente regulado |
| `runt_fee` | decimal (COP) | Tasa RUNT | Componente regulado |
| `total` | decimal (COP) | `premium` + `adres_contribution` + `runt_fee` | Valor que se cobra; la importación valida la suma |
| `special_rate` | boolean | Sí / no | Marca categorías con tarifa especial (descuento regulado) |
| `valid_from`, `valid_to` | date | 2026-01-01 → 2026-12-31 | Vigencia anual |

**Campos que pide el formulario SOAT**: categoría, servicio (particular o público), cilindraje en c.c., año del modelo, número de pasajeros y toneladas. Los campos de cilindraje, pasajeros y toneladas aparecen solo para las categorías que los usan. Con ellos el calculador `soat_table` busca la fila vigente; el valor de la solicitud es `total`, y en `rate_details` quedan prima, ADRES, RUNT y código de tarifa.

**Validaciones al importar**: rangos sin solapes dentro de una misma categoría, servicio y vigencia (si dos filas coinciden con el mismo vehículo, se rechaza el archivo), `total` igual a la suma de componentes y todas las categorías con al menos una fila. Si el tarifario real trae otras columnas (por ejemplo, vehículos eléctricos), se agregan como campos nuevos de `soat_rate` sin cambiar la interfaz `RateCalculator`.

---

## 5. Flujos funcionales y estados

La solicitud y el pago tienen ciclos de estado independientes; el estado de la solicitud se deriva de sus pagos aprobados y de su modo de pago.

### Estados de la solicitud

| Estado | Llega desde | Significado |
| --- | --- | --- |
| `pendiente_pago` | Creación (Prepago) | Espera confirmación de Refácil |
| `por_pagar` | Creación (7 días) o pago rechazado/expirado | Activa, con saldo y fecha límite |
| `orden_generada` | Creación (Sin método) | Orden emitida, sin cobro en línea |
| `vencida` | `por_pagar` al pasar `due_date` (cron) | Saldo pendiente fuera de plazo |
| `pagada` | Cualquiera con saldo, cuando `balance` = 0 | Lista para prestar el servicio |
| `en_proceso` / `finalizada` | `pagada` | Servicio en ejecución / prestado (lo actualiza el Distribuidor manualmente) |
| `anulada` | Cualquiera sin pago aprobado | Cancelada por Distribuidor |

**Avance del servicio (manual)**: el Distribuidor mueve la solicitud `pagada` → `en_proceso` → `finalizada` desde el detalle o en lote desde el listado (acción VBO), con nota opcional. Cada cambio guarda quién y cuándo lo hizo (revisión de la entidad) y notifica por correo al CDA. Permiso `update service_request progress` (solo Distribuidor). Solo el administrador del sitio puede devolver una solicitud `finalizada` a un estado anterior.

**Content Moderation está pensado para flujos editoriales de publicación y no encaja con estados de negocio derivados de pagos**; se implementa un servicio `rtm_core.request_state_manager` con las transiciones permitidas y eventos (`RequestStatusChangedEvent`) para auditoría y notificaciones.

### Estados del pago

`pendiente` → `en_proceso` (redirigido a Refácil) → `aprobado` | `rechazado` | `expirado` | `en_revision`.

- Un pago entra a `en_revision` cuando Refácil reporta éxito pero `realAmount` ≠ `total_amount` (se genera alerta al Distribuidor y no libera saldo hasta su resolución). Desde `en_revision`, solo el Distribuidor puede resolverlo hacia `aprobado` (si valida el abono/conciliación) o `rechazado` / `anulado` con motivo.
- Un pago `aprobado` solo pasa a `anulado` por Distribuidor con motivo (`void_reason`); al anularse, los `payment_item` dejan de sumar en `paid_amount` y la solicitud vuelve a `por_pagar` o `vencida` según `due_date` (o `orden_generada` si su modo es `sin_metodo`).

### Flujo A — Prepago

1. El usuario abre *Nueva solicitud*, elige tipo (RTM/SOAT) y modo **Prepago**.
2. El sistema calcula el valor y guarda la solicitud en `pendiente_pago`.
3. Se crea un `payment` (`channel` = `refacil`, `status` = `pendiente`) y un `payment_item` por el valor total.
4. Se invoca Refácil para crear la transacción y se redirige al usuario a la URL de pago.
5. Refácil notifica por webhook; el sistema valida firma y monto, marca el pago `aprobado` (o `rechazado` / `expirado` / `en_revision`) y recalcula la solicitud.
6. El usuario vuelve a la página de retorno, que muestra el resultado consultando `/payment/status` y el estado local (nunca los parámetros de la URL).

### Flujo B — Pago 7 días (individual o por bloque)

1. El usuario crea una o varias solicitudes en modo **Pago 7 días**; quedan `por_pagar` con `due_date`.
2. En *Mis solicitudes por pagar* selecciona una o varias (casillas con VBO) y pulsa *Pagar seleccionadas*.
3. El sistema valida mismo CDA, saldo pendiente y que ninguna tenga un pago `en_proceso` o `en_revision`.
4. Se crea un único `payment` con un `payment_item` por solicitud y se continúa como en el Flujo A, pasos 4 a 6.
5. Un cron diario marca `vencida` las que superan `due_date`, envía recordatorios a 2 días y el día del vencimiento, y bloquea nuevas solicitudes a 7 días para toda la organización mientras tenga vencidas. El plazo es de días calendario y no se aplican recargos por mora.

### Flujo C — Sin método de pago

1. El Distribuidor crea la solicitud en modo **Sin método**; queda `orden_generada` y se genera un PDF de orden de pago con referencia.
2. Cuando se recibe el dinero, el Distribuidor registra un pago manual (`channel` = `manual`) seleccionando una o varias órdenes y adjunta el soporte (`private://`).
3. Al guardar como `aprobado`, las solicitudes pasan a `pagada`.

**Concurrencia**: al crear un pago se bloquean las solicitudes incluidas (Lock API) para impedir dos pagos simultáneos sobre la misma solicitud.

---

## 6. Integración con la pasarela Refácil

El cobro en línea usa **Refácil Pay API 2.0** con *Payment Link*: la plataforma crea un link de pago, redirige al usuario a la pasarela de Refácil (todos los medios: PSE, tarjetas, Nequi, Daviplata, etc.) y recibe el resultado por webhook. La integración vive en el submódulo `rtm_refacil` detrás de una interfaz `PaymentGatewayInterface`. Fuente: [documentación FAAS API de Refácil](https://documenter.getpostman.com/view/35146358/2sA3QpDEFA).

### Ambientes y autenticación

| Concepto | Valor |
| --- | --- |
| URL base QA | `https://pay-api.qa.refacil.co/` |
| URL base producción | `https://pay-api.refacil.co/` (mismas rutas) |
| Login | `POST /auth/login` con `username` y `password` → token Bearer (JWT) |
| Vigencia del token Bearer | 2 horas desde el login; no se extiende con el uso |
| Token transaccional | `POST /trx-token/generate` con `service` = `/cash-in/generate/payment-link/token`; un solo uso, válido 60 segundos; va en el header `x-transaction-token` |
| Credenciales | Se solicitan a `soportetecnico@refacil.com`; las de QA siguen activas hasta 30 días después de certificar en producción |

El token Bearer se guarda en caché/State con expiración de 110 minutos. Para respetar el límite de 5 logins por minuto por IP ante concurrencia, la renovación del token debe usar un lock (Lock API) antes de invocar `/auth/login`. Ante un 401 o 403 se invalida el token cacheado, se hace un nuevo login y se reintenta la llamada **una sola vez**; si falla de nuevo se detiene y se alerta.

### Llamadas que usa la plataforma

| Paso | Endpoint | Datos clave |
| --- | --- | --- |
| 1. Token transaccional | `POST /trx-token/generate` | Un token nuevo por cada link generado |
| 2. Crear link de pago | `POST /cash-in/generate/payment-link/token` | `amount`, `reference1` (UUID del intento de pago, máx. 36 caracteres), `expiresIn` (minutos), `returnUrl`, `showSummary`, `webhookUrl`, `userMetadata` (`identifier`, `ip`, `urlCommerce`), `reference2.Label` (nombre, documento del pagador, descripción) |
| Respuesta | — | `data.url` (a donde se redirige al usuario) y `data.reference` (referencia Refácil, se guarda en `gateway_transaction_id`) |
| 3. Consultar estado | `POST /payment/status` con `reference`, o `POST /payment/customer-reference/status` con `customerReference` (= `reference1`) | Devuelve `status` |

**Correspondencia de estados**

| `status` Refácil | Significado | Estado del `payment` |
| --- | --- | --- |
| 2 | Aprobada | `aprobado` |
| 1 | Pendiente | `en_proceso` |
| 9 | En proceso | `en_proceso` |
| 0 | Rechazada | `rechazado` |
| 3 | Fallida | `rechazado` |
| 5 | Cancelada | `expirado` |

### Webhook y firma

- La URL de notificación `/api/refacil/webhook` se envía en `webhookUrl` en cada link. Según Refácil, el endpoint no lleva autenticación, así que la seguridad depende de validar la firma. Además se configura un *webhook de respaldo* (`/user-webhooks`) con la misma URL.
- **La firma no es JWT, es HMAC-SHA1**: se concatena `referenceId-resourceId-amount-updatedAt-HASH_KEY` y se calcula HMAC-SHA1 con `HASH_KEY` en hexadecimal. El resultado debe ser igual al campo `sign` del cuerpo (comparado en tiempo constante con `hash_equals()`). `HASH_KEY` lo entrega el soporte de Refácil y se guarda en el módulo Key.
- El cuerpo trae, entre otros, `reference1` (nuestro UUID), `referenceKey`, `status`, `realAmount` (valor pagado), `amount` (valor neto después del costo), `cost`, `paymentMethod`, `bankName`, `updatedAt`, `sign` y, si hay rechazo, `error.code` y `error.message`.
- La ruta solo acepta POST, no usa sesión ni caché y responde 200 rápido. El procesamiento se hace en una cola. Guardar cada notificación recibida en `payment_transaction` es requisito de la certificación de Refácil.

### Reglas

- Cada intento de pago genera un `reference1` nuevo (UUID), lo que da idempotencia ante reintentos.
- Se usa `showSummary` = `false` con `returnUrl` = `/pagos/{payment}/retorno`. En ese caso Refácil exige que, al volver el usuario, se consulte `/payment/status` antes de mostrar el resultado.
- Se valida que `realAmount` coincida con `total_amount`; si no, el pago queda `en_revision` y se alerta al Distribuidor.
- Un webhook repetido para un pago ya `aprobado` se registra en `payment_transaction` y se ignora.
- `expiresIn` del link: 60 minutos (configurable). Un cron cada 15 minutos consulta `/payment/status` de los pagos `en_proceso` con más de 30 minutos, por si no llega el webhook.
- No se guardan datos de tarjeta, el token Bearer ni `HASH_KEY` en logs.
- **Costo de Refácil**: lo asume la distribuidora. El CDA paga exactamente el valor de sus solicitudes, sin recargo. De cada notificación se guardan en el pago `gateway_cost` (`cost`) y `net_amount` (`amount`, lo que efectivamente recibe la distribuidora), para conciliación y reportes.
- **Datos de Refácil disponibles**: se tienen usuario, contraseña y `HASH_KEY`; no hay `brandId` de marca blanca. El campo `brandId` es opcional, así que no se envía y Refácil usa su marca por defecto (79). Queda como ajuste opcional en la configuración de `rtm_refacil` por si más adelante se obtiene uno. Usuario, contraseña y `HASH_KEY` van en el módulo Key (variable de entorno o archivo fuera del repositorio), nunca en la base de datos exportable, en el código ni en este documento.

### Certificación con Refácil

Antes de salir a producción se recorren tres etapas: pruebas completas en QA con el checklist de Refácil, validación de su equipo técnico y habilitación en producción. El checklist revisa login, consulta y venta; manejo de errores 400, 401, 403, 404 y 500; renovación del token vencido; consultas de transacción; idempotencia en reintentos; y HTTPS sin tokens en logs. Las pruebas de carga se piden con 48 horas de anticipación y solo se hacen martes a jueves de 2:00 a 6:00 p. m. (hora de Colombia).

---

## 7. Menú y vistas por rol

Hay un solo menú (`rtm-main`) y cada ítem se muestra u oculta según el permiso de su ruta; así CDA y Distribuidor ven las mismas secciones con distinto alcance de datos, y el Distribuidor suma las de gestión. El menú se renderiza en el tema `rtm_theme` (en `web/themes/custom/rtm_theme`), con barra lateral en escritorio y menú colapsable en móvil, sin depender de Claro/Gin en el front y **sin afectar las rutas administrativas heredadas bajo `/admin/config/prodepem/rtm-admin/*` ni los webforms públicos actuales**.

### Estructura del menú

| Ítem del menú | Ruta | CDA | Distribuidor | Permiso que controla el acceso |
| --- | --- | --- | --- | --- |
| Inicio (tablero) | `/panel` | Sí: sus indicadores | Sí: indicadores globales | `access rtm dashboard` |
| Nueva solicitud › RTM | `/solicitudes/nueva/rtm` | Sí | Sí | `create service_request rtm` |
| Nueva solicitud › SOAT | `/solicitudes/nueva/soat` | Sí | Sí | `create service_request soat` |
| Solicitudes | `/solicitudes` | Sí: propias | Sí: todas | `view own` / `view any service_request` |
| Solicitudes › Por pagar | `/solicitudes/por-pagar` | Sí | Sí | `pay service_request` |
| Pagos | `/pagos` | Sí: propios | Sí: todos | `view own` / `view any payment` |
| Pagos › Registrar pago manual | `/pagos/manual` | No | Sí | `register manual payment` |
| Reportes | `/reportes` | Sí: propios | Sí: globales | `access rtm reports` |
| Administración › CDAs | `/admin/rtm/cda` | No | Sí | `administer rtm_cda` |
| Mi organización › Usuarios | `/organizacion/usuarios` | Solo `cda_admin` | No (gestiona desde Administración › CDAs) | `manage own organization users` |
| Administración › Usuarios | `/admin/people` (vista filtrada) | No | Opcional | `administer users` o rol delegado |
| Administración › Tarifas y configuración | `/admin/config/rtm` | No | Según permiso (`administer service rates`) | `administer rtm settings` / `administer service rates` |
| Mi cuenta / Salir | `/user` | Sí | Sí | Autenticado |

### Vistas (Views) del sitio

Cada vista es una sola, con el alcance resuelto por el query alter de acceso; no se duplican vistas por rol. Los campos o filtros solo de Distribuidor (CDA, usuario creador) se ocultan con un plugin de acceso por permiso en el handler.

| Vista (machine name) | Displays | Base table / relaciones | Quién la usa |
| --- | --- | --- | --- |
| `rtm_dashboard` | Bloques: solicitudes por estado, por pagar, vencidas, recaudo del mes | `service_request`, `payment` (agregaciones) | Ambos |
| `service_requests` | Page `/solicitudes`, export CSV/XLSX | `service_request` → `payment_item` (inversa) → `payment` | Ambos |
| `service_requests_to_pay` | Page `/solicitudes/por-pagar` con VBO *Pagar seleccionadas* | `service_request` filtrado `balance` > 0 y modo 7 días | Ambos |
| `payments` | Page `/pagos`, export CSV/XLSX | `payment` → `payment_item` → `service_request` | Ambos |
| `request_payments` | Bloque en el detalle de la solicitud: sus pagos | `payment_item` con argumento `service_request_id` | Ambos |
| `payment_requests` | Bloque en el detalle del pago: sus solicitudes | `payment_item` con argumento `payment_id` | Ambos |
| `rtm_reports` | Pages por reporte (sección 8) + exportaciones | Según reporte | Ambos |
| `rtm_cda_admin` | Page `/admin/rtm/cda` | `rtm_cda` | Distribuidor |
| `cda_users` | Page `/organizacion/usuarios` con contador "7 de 10 usuarios"; bloque en la ficha del CDA para el Distribuidor | `users_field_data` filtrado por `cda_id` del usuario actual (o del CDA en contexto) | Administrador de organización, Distribuidor |

**Módulos contrib y librerías**:
- Ya presentes en `composer.json`: Views Data Export (`views_data_export`), `dompdf/dompdf` (usable como motor PDF con `entity_print` o servicio propio).
- Por incorporar en `composer.json`: Views Bulk Operations (`views_bulk_operations`), Better Exposed Filters (`better_exposed_filters`), Charts (`charts`), Entity Print (`entity_print`), Key (`key`), Config Split (`config_split`), Better Login (`betterlogin`), Login And Logout Redirect Per Role (`login_redirect_per_role`), `phpoffice/phpspreadsheet`, Symfony Mailer (`symfony_mailer`), Honeypot (`honeypot`), Password Policy (`password_policy`), TFA (`tfa`), Flood Control (`flood_control`).

---

## 8. Listados y reportes con filtros

Los dos listados principales muestran cada registro con su contraparte: la solicitud con sus pagos y el pago con sus solicitudes. Como la relación es M:N, la columna asociada se muestra agregada (lista de números enlazados) para no duplicar filas.

### Listado de solicitudes (`/solicitudes`)

| Columna | Fuente |
| --- | --- |
| N.º solicitud (enlace al detalle) | `request_number` |
| Tipo | Bundle (RTM / SOAT) |
| Placa | `vehicle_plate` |
| Titular | `holder_name`, `holder_doc_number` |
| CDA (solo Distribuidor) | `cda_id` |
| Modo de pago | `payment_mode` |
| Valor / Pagado / Saldo | `amount`, `paid_amount`, `balance` |
| Estado | `status` (etiqueta de color) |
| Fecha límite | `due_date` |
| Pagos asociados | `payment_number` de cada `payment_item`, agregados |
| Creada | `created` |
| Acciones | Ver, Pagar (si saldo > 0), Descargar orden, Anular y Marcar en proceso / finalizada (Distribuidor; también en lote) |

**Filtros expuestos**: rango de fechas de creación, tipo, estado (múltiple), modo de pago, placa, documento del titular, n.º de solicitud, n.º de pago, CDA y usuario creador (solo Distribuidor), "solo con saldo" y "vencidas".

### Listado de pagos (`/pagos`)

| Columna | Fuente |
| --- | --- |
| N.º pago (enlace al detalle) | `payment_number` |
| Canal | `channel` (Refácil, manual, orden) |
| CDA (solo Distribuidor) | `cda_id` |
| Valor total | `total_amount` |
| Estado | `status` |
| Referencia / Id Refácil | `gateway_reference`, `gateway_transaction_id` |
| Fecha de pago | `paid_at` |
| Solicitudes asociadas | `request_number` de cada `payment_item`, agregados, con cantidad |
| Acciones | Ver, Comprobante PDF, Reintentar (rechazado/expirado), Anular (Distribuidor) |

**Filtros expuestos**: rango de fechas de pago, estado, canal, n.º de pago, referencia Refácil, n.º de solicitud, placa, CDA (solo Distribuidor).

Ambos listados exportan a CSV y XLSX con los filtros aplicados, paginan de 50 en 50 y ordenan por fecha descendente.

### Reportes

*(Nota: los reportes nuevos en `/reportes` son para la nueva operación RTM/SOAT y coexisten con los reportes actuales de Equidad Seguros en `/admin/config/prodepem/rtm-admin/reportes-equidad`.)*

| Reporte | Contenido | CDA | Distribuidor |
| --- | --- | --- | --- |
| Recaudo por período | Total aprobado por día/semana/mes, por canal y modo de pago; para el Distribuidor, además, costo de Refácil y valor neto | Propio | Global y por CDA |
| Cartera 7 días | Saldo por pagar y vencido, con antigüedad (0–7, 8–15, 16–30, > 30 días) | Propia | Global y por CDA |
| Solicitudes por tipo y estado | Conteo y valor de RTM y SOAT por estado | Propio | Global y por CDA |
| Órdenes sin método pendientes | Órdenes generadas sin pago registrado | — | Global |
| Conciliación Refácil | Pagos aprobados localmente vs. reportados en `payment_transaction`; diferencias | — | Global |
| Ranking de CDAs | Volumen de solicitudes y recaudo por CDA | — | Global |

---

## 9. Login profesional

El login pasa a una página propia de marca, a pantalla completa y sin las regiones del tema (sin menú ni bloques). La base es el módulo contrib [Better Login](https://www.drupal.org/project/betterlogin) (`betterlogin`, versión compatible con Drupal 11), que reemplaza las páginas de login, recuperar contraseña y restablecer contraseña con plantillas propias. Esas plantillas se sobrescriben en `rtm_theme` para aplicar la imagen de la aseguradora.

**Antes de instalarlo**: revisar el estado de mantenimiento del módulo en drupal.org. Si no estuviera activo o compatible con Drupal 11.2, el plan B es el mismo diseño con plantillas `page--user--login.html.twig`, `page--user--password.html.twig` y `page--user--reset.html.twig` propias en `rtm_theme`, sin cambiar el resto de esta sección.

**Compatibilidad con el sitio existente**: aplicar el diseño y redirecciones de forma que los administradores sigan accediendo sin fricción a `/admin/*` y sin afectar rutas públicas anónimas de Webform (`/seguro-educativo`, `/pago-seguro-educativo`, Equidad y Touch).

### Redirección después del login por rol

Se usa el módulo contrib [Login And Logout Redirect Per Role](https://www.drupal.org/project/login_redirect_per_role) (`login_redirect_per_role`). Permite definir una URL de bienvenida por rol al iniciar y al cerrar sesión, con prioridad entre roles y soporte de tokens. Se configura en `/admin/people/login-and-logout-redirect-per-role`.

| Prioridad | Rol | Después del login | Después del logout |
| --- | --- | --- | --- |
| 1 | `administrator` | `/admin/content` | `/user/login` |
| 2 | `distribuidor` | `/panel` (indicadores globales) | `/user/login` |
| 3 | `cda_admin` | `/panel` (indicadores de su organización) | `/user/login` |
| 4 | `cda_colaborador` | `/panel` (o `/solicitudes/nueva/rtm` si se prefiere llevarlo directo a crear) | `/user/login` |

Un usuario con varios roles toma la URL del rol de mayor prioridad. Si el login llega con un `?destination=` (por ejemplo, desde un enlace de correo a una solicitud), se respeta ese destino. La configuración se exporta con config sync.

- **Diseño**: dos columnas en escritorio (imagen o ilustración institucional con el mensaje de la marca a la izquierda, formulario a la derecha); una sola columna en móvil. Logo, colores y tipografía de la aseguradora.
- **Formulario**: campos "Correo o usuario" y "Contraseña" con etiquetas visibles, botón de mostrar contraseña, enlace "¿Olvidó su contraseña?" y mensajes de error claros en español sin revelar si el usuario existe.
- **Accesos**: se oculta el registro público (`user.settings:register = admin_only`; las cuentas las crea el Distribuidor o el admin); se permite login con correo (módulo Email Registration o `hook_form_alter`).
- **Seguridad**: límite de intentos (Flood control nativo + UI opcional), reCAPTCHA invisible o Honeypot tras 3 intentos fallidos, política de contraseñas (Password Policy) y segundo factor opcional para Distribuidor (TFA).
- **Después del login**: según la tabla de redirección por rol.
- **Accesibilidad**: contraste AA, foco visible y navegación por teclado.
- **Páginas hermanas**: recuperar contraseña y restablecer contraseña usan el mismo diseño.

---

## 10. Requisitos no funcionales, criterios de aceptación y pendientes

### Requisitos no funcionales

- **Plataforma**: Drupal 11.2+ (proyecto ya corriendo sobre Drupal 11.2.8), PHP 8.3, MySQL 8.0 / MariaDB 10.6+ (entorno local Lando); configuración versionada con Config Sync y Config Split por ambiente (`dev`, `qa`, `prod`).
- **Seguridad**: HTTPS obligatorio, archivos de soporte en sistema privado (`private/` fuera del webroot), credenciales en Key, registro de auditoría de cambios de estado (quién, cuándo, antes/después) y cumplimiento de la Ley 1581 de 2012 de protección de datos personales.
- **Rendimiento**: listados con 100.000 solicitudes responden en menos de 2 s con filtros indexados (`status`, `cda_id`, `created`, `vehicle_plate`, `request_number`).
- **Pruebas**: Kernel tests del cálculo de saldos y de la relación M:N; Functional tests de acceso por rol (un CDA nunca ve datos de otro); pruebas de webhook con respuestas simuladas de Refácil; verificación de no regresión sobre `prodepem_solicitudes_rtm` y `gestion_cobranzas`.
- **Notificaciones**: correo al crear solicitud, al aprobar o rechazar un pago y antes del vencimiento a 7 días (Symfony Mailer, validando convivencia o migración limpia respecto a `drupal/smtp` actualmente instalado para los webforms existentes).

### Criterios de aceptación

- [ ] Un CDA con permiso Prepago crea una solicitud RTM, paga en Refácil y la ve `pagada` con su pago asociado.
- [ ] Un CDA con permiso 7 días crea tres solicitudes y las paga en un solo pago; el pago muestra las tres y cada solicitud muestra el pago.
- [ ] Un usuario sin el permiso de un modo de pago no ve ese modo en el formulario y la API/validación de servidor lo rechaza.
- [ ] Un CDA no puede ver ni por URL directa solicitudes o pagos de otro CDA (respuesta 403).
- [ ] El Distribuidor ve toda la base, filtra por CDA y exporta a XLSX.
- [ ] Un webhook repetido no duplica el pago ni altera saldos.
- [ ] Una solicitud a 7 días (calendario) no pagada pasa a `vencida` el día 8.
- [ ] El login muestra el nuevo diseño en escritorio y móvil y bloquea tras intentos fallidos.
- [ ] Dos colaboradores del mismo CDA ven las solicitudes y pagos que creó cualquiera de los dos.
- [ ] Un administrador de organización crea usuarios hasta 10; el usuario 11 es rechazado con mensaje claro, también al desbloquear una cuenta.
- [ ] Un colaborador no ve el menú *Mi organización* y recibe 403 en `/organizacion/usuarios`.
- [ ] Un administrador de organización no puede ver ni editar usuarios de otra organización ni asignar roles distintos de `cda_admin` y `cda_colaborador`.
- [ ] Con una solicitud vencida, ningún usuario del CDA ve el modo Pago 7 días habilitado; al pagarla, el modo vuelve a estar disponible. El valor a pagar no cambia por la mora.
- [ ] Con un cupo de 1.000.000 COP y 800.000 COP pendientes, una solicitud a 7 días de 300.000 COP es rechazada y una de 200.000 COP se acepta; al pagar las pendientes, el cupo disponible vuelve a 1.000.000 COP.
- [ ] No es posible pagar una fracción de una solicitud: el valor de cada línea del pago es el valor completo de su solicitud y no se puede editar.
- [ ] Al importar el tarifario en Excel con vigencia futura, las solicitudes siguen usando la tarifa actual hasta esa fecha; las solicitudes ya creadas conservan su valor.
- [ ] El Distribuidor marca varias solicitudes pagadas como finalizadas en una sola acción; el CDA ve el nuevo estado y el historial muestra quién hizo el cambio. Un CDA no puede cambiar estos estados.
- [ ] Los módulos existentes (`prodepem_solicitudes_rtm`: webforms Equidad, Touch, Seguro Educativo, reportes Equidad, REST `/api/rtm/*`; y `gestion_cobranzas`) siguen operando sin regresiones.

### Pendientes

- Confirmar las columnas reales del tarifario interno de SOAT cuando se definan; hoy están simuladas con la estructura de la tarifa oficial.
- Confirmar si, tras certificar la Fase 1, el webform legado `solicitud_de_revision_tecnico_me` se mantiene en paralelo o se retira/redirige hacia `/solicitudes/nueva/rtm`.
