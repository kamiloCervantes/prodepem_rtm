# Plan de Pruebas Manuales — Plataforma RTM/SOAT (Etapas 1 a 5)

Este documento reúne el guion paso a paso de pruebas manuales (QA) para validar las funcionalidades implementadas en `rtm_core` desde la **Etapa 1** hasta la **Etapa 5**, verificando además la convivencia con el módulo legado `prodepem_solicitudes_rtm`.

> **Nota de alcance:** Hasta la Etapa 5 los pagos en línea utilizan la pasarela simulada `FakeGateway`. La integración real con **Refácil Pay API 2.0** corresponde a la Etapa 6 (`rtm_refacil`).

---

## 1. Preparación previa y datos de prueba

### 1.1 Comandos iniciales en el servidor (opcional para datos legados)

```bash
# Confirmar estado general y ruta privada (../private)
vendor/drush/drush/drush status

# Sincronizar CDAs desde la taxonomía existente 'cdas' (si existen términos)
vendor/drush/drush/drush rtm-core:sync-cdas-from-taxonomy -v

# Migrar tipos de vehículo y reglas de cotización RTM actuales (si existen)
vendor/drush/drush/drush rtm-core:migrate-legacy-rates --valid-from=2026-01-01 -v
```

### 1.2 Archivos de prueba (fixtures) incluidos

Para probar el importador Excel/CSV sin armar archivos desde cero, usa los archivos ubicados en `web/modules/custom/rtm_core/tests/fixtures/`:

- `service_rates_valid.csv`: tarifas RTM válidas (`MOTO`, `LIVIANO`, `PESADO`).
- `soat_rates_valid.csv`: tarifario SOAT válido con las 10 categorías oficiales.
- `soat_rates_overlap.csv`: archivo inválido con solapamiento de rangos (para probar rechazo).
- `soat_rates_bad_total.csv`: archivo inválido con suma incorrecta (`total != prima + ADRES + RUNT`) y categorías faltantes.

---

## 2. Bloque 0 — Convivencia con lo legado y registro privado

- [ ] **Webform legado anónimo:** En una ventana de incógnito (sin iniciar sesión), abrir el webform actual (`solicitud_de_revision_tecnico_me`) y confirmar que carga y funciona con normalidad.
- [ ] **Registro público desactivado:** En incógnito, navegar a `/user/register` -> debe responder **403 (Acceso denegado)**.
- [ ] **Reportes y admin legados:** Con un usuario `administrator` (o con permiso `administer rtm solicitudes`), abrir `/admin/config/prodepem/rtm-admin/*` y los reportes actuales de `prodepem_solicitudes_rtm` -> deben seguir operativos sin cambios.

---

## 3. Bloque 1 — Configuración y tarifario (`administrator`)

Iniciar sesión con rol **`administrator`**.

### 3.1 Ajustes globales, tipos de solicitud y modos de pago
- [ ] Abrir `/admin/config/rtm/settings` -> confirmar valores por defecto (`7` días de crédito, bloqueo por vencidas activo, `60` minutos de expiración de link) y guardar una actualización de prueba.
- [ ] Abrir `/admin/config/rtm/service-request-types` -> confirmar tipos `rtm` (`vehicle_type_table`) y `soat` (`soat_table`).
- [ ] Abrir `/admin/config/rtm/payment-modes` -> confirmar modos `prepago`, `pago_7_dias` y `sin_metodo`.

### 3.2 Plantillas e importación de tarifarios (`/admin/config/rtm/tarifas/importar`)
- [ ] Descargar ambas plantillas `.xlsx`:
  - `/admin/config/rtm/tarifas/plantilla/service_rate`
  - `/admin/config/rtm/tarifas/plantilla/soat_rate`
- [ ] Subir `soat_rates_overlap.csv` seleccionando *Tarifario SOAT* -> debe **rechazar** indicando el solapamiento entre filas.
- [ ] Subir `soat_rates_bad_total.csv` -> debe **rechazar** indicando diferencia en el total y categorías faltantes.
- [ ] Subir `service_rates_valid.csv` seleccionando *Tarifas por tipo de vehículo* -> revisar vista previa (3 nuevas, 3 tipos de vehículo nuevos) y pulsar **Confirmar importación**.
- [ ] Subir `soat_rates_valid.csv` seleccionando *Tarifario SOAT* -> revisar vista previa y confirmar importación en batch.
- [ ] Verificar los registros importados en `/admin/config/rtm/tarifas` y `/admin/config/rtm/tarifas-soat`.

---

## 4. Bloque 2 — Organizaciones CDA y usuarios base (`distribuidor` y `administrator`)

1. Como `administrator`, ir a `/admin/people/create` y crear un usuario con rol **`distribuidor`** (ej. `distribuidor@test.com`).
2. Iniciar sesión como **`distribuidor`**:
   - [ ] Intentar abrir `/admin/config/rtm/settings` -> debe devolver **403**.
   - [ ] Abrir `/admin/rtm/cda` y entrar a `/admin/rtm/cda/add`.
   - [ ] Crear **CDA A** (`max_users: 10`, `credit_enabled: TRUE`, `credit_limit: 1000000.00`, `status: Activo`).
   - [ ] Crear **CDA B** (`max_users: 10`, `credit_enabled: TRUE`, `credit_limit: 1000000.00`, `status: Activo`).
3. Volver como **`administrator`** en `/admin/people/create`:
   - [ ] Crear `admin_cda_a@test.com` con rol **`cda_admin`** y asignando **CDA A** en el campo `cda_id`.
   - [ ] Crear `colab_cda_b@test.com` con rol **`cda_colaborador`** y asignando **CDA B** en el campo `cda_id`.
   - [ ] *(Para probar el flujo 7 días desde UI)* En `/admin/people/permissions`, conceder el permiso `use payment mode pago_7_dias` al rol `cda_colaborador` (o crear un rol auxiliar para pruebas de crédito).

---

## 5. Bloque 3 — Gestión de usuarios por organización (`cda_admin`)

Iniciar sesión como **`admin_cda_a@test.com`** (administrador de **CDA A**).

- [ ] Abrir `/organizacion/usuarios` -> debe mostrar el contador **`1 de 10 usuarios`** y el botón **Nuevo usuario**.
- [ ] Abrir `/organizacion/usuarios/nuevo`:
  - Confirmar que la organización está fija en **CDA A**.
  - Confirmar que **no** se pueden asignar roles `distribuidor` ni `administrator`.
  - Crear `colab_cda_a@test.com` con rol `cda_colaborador`.
- [ ] Verificar que `/organizacion/usuarios` ahora muestra **`2 de 10 usuarios`** y lista a `colab_cda_a@test.com`.
- [ ] Intentar abrir `/organizacion/usuarios/{UID_de_colab_cda_b}/edit` -> debe devolver **403**.
- [ ] Intentar editar tu propio usuario (`admin_cda_a`) para quitarte el rol de administrador o bloquearte -> el formulario debe impedirlo.
- [ ] *(Opcional prueba de cupo de usuarios)* Editar **CDA A** como `distribuidor` bajando `max_users` a `2` -> como `admin_cda_a`, verificar en `/organizacion/usuarios` que dice `2 de 2 usuarios` y el botón **Nuevo usuario** aparece deshabilitado. Restaurar `max_users` a `10` al finalizar.

---

## 6. Bloque 4 — Solicitudes RTM/SOAT y Flujo Prepago (`cda_colaborador`)

### 6.1 Creación y cálculo AJAX (`colab_cda_a@test.com`)
- [ ] Confirmar que `/organizacion/usuarios` devuelve **403** para un colaborador.
- [ ] Abrir `/solicitudes/nueva/rtm`:
  - Seleccionar `Automovil / Camioneta Liviana` (`LIVIANO`) -> confirmar que el recuadro de tarifa muestra automáticamente **`$310.000 COP`**.
  - Ingresar placa válida (ej. `ABC123`), datos del titular, dejar **Prepago** y enviar.
- [ ] Confirmar redirección a `/pagos/{id}/fake-checkout`. Hacer clic en **Continuar y consultar resultado del pago** (`/pagos/{id}/retorno`).
- [ ] Verificar que redirige a `/pagos/{id}`:
  - Estado del pago: **Aprobado**.
  - En *Solicitudes incluidas en este pago* aparece la solicitud en estado **Pagada** (`balance = $0`).
  - Confirmar que **no** son visibles los campos `Costo pasarela (Distribuidor)` ni `Neto recibido (Distribuidor)`.
  - Descargar el comprobante en `/pagos/{id}/comprobante` -> debe descargar un PDF válido.
- [ ] Abrir `/solicitudes/nueva/soat`:
  - Seleccionar categoría `Autos familiares`, servicio `Particular`, año modelo `2022`, cilindraje `1600` -> confirmar cálculo automático **`$594.900 COP`**.

### 6.2 Aislamiento entre organizaciones (CDA B vs CDA A)
Iniciar sesión como **`colab_cda_b@test.com`** (**CDA B**):
- [ ] Abrir `/solicitudes` y `/pagos` -> no debe aparecer ningún registro de **CDA A**.
- [ ] Intentar acceder directamente a `/solicitudes/{id_de_CDA_A}` -> debe devolver **403**.
- [ ] Intentar acceder directamente a `/pagos/{id_de_CDA_A}` -> debe devolver **403**.
- [ ] Intentar acceder a `/pagos/linea/{payment_item_id}/edit` -> debe devolver **403** (montos de líneas no editables).

---

## 7. Bloque 5 — Pago por bloque (7 días), pagos manuales y avance de estado

### 7.1 Pago por bloque a 7 días (`colab_cda_a@test.com`)
*(Requiere tener asignado el permiso `use payment mode pago_7_dias`).*

- [ ] En `/solicitudes/nueva/rtm`, verificar el banner superior con el cupo disponible (`$1.000.000 de $1.000.000 COP`).
- [ ] Crear **2 solicitudes** RTM en modo **Pago a 7 días** (`$310.000` cada una):
  - Ambas deben quedar en estado **Por pagar** con `due_date` a +7 días.
  - Al intentar crear una cuarta solicitud que exceda el cupo restante, el formulario debe rechazar **Pago a 7 días** por cupo insuficiente y sugerir **Prepago**.
- [ ] Abrir `/solicitudes/por-pagar`:
  - Seleccionar las 2 solicitudes pendientes y pulsar **Pagar seleccionadas**.
  - Confirmar en `/pagos/{id}/fake-checkout` -> el pago queda **Aprobado** con el total sumado (`$620.000 COP`), lista ambas solicitudes y libera el cupo de **CDA A**.
- [ ] Entrar al detalle de cualquiera de las 2 solicitudes (`/solicitudes/{id}`) -> en *Pagos asociados* debe mostrarse el pago por bloque vinculado; descargar también la orden en `/solicitudes/{id}/orden-pago` (PDF).

### 7.2 Revisión de márgenes, anulación, pago manual y avance (`distribuidor`)
Iniciar sesión como **`distribuidor@test.com`**:
- [ ] Abrir `/pagos/{id}` del pago por bloque anterior:
  - Confirmar que **sí** aparecen las filas `Costo pasarela (Distribuidor)` y `Neto recibido (Distribuidor)`.
- [ ] Probar **Anular pago** (`/pagos/{id}/anular`):
  - Ingresar un motivo obligatorio y confirmar.
  - Verificar que el pago pasa a **Anulado**, ambas solicitudes regresan a **Por pagar** (o **Vencida** si la fecha límite ya pasó) y el cupo vuelve a descontarse.
- [ ] Probar **Flujo C (Sin método de pago y pago manual)**:
  - En `/solicitudes/nueva/rtm`, seleccionar una CDA, modo **Sin método de pago** y crear la solicitud -> queda en **Orden generada**.
  - Ir a `/pagos/manual`, seleccionar esa orden, ingresar referencia de consignación, adjuntar un archivo PDF o imagen (se almacena en `private://rtm-soportes/...`) y pulsar **Registrar y aprobar pago manual**.
  - Verificar que el pago queda **Aprobado** y la solicitud pasa a **Pagada**.
- [ ] Probar **Avance de estado**:
  - En `/solicitudes/{id}` de una solicitud en estado **Pagada**, usar **Marcar en proceso** y luego **Marcar finalizada** agregando una nota.
  - Verificar en *Historial de estados y revisiones* que se crearon las revisiones con usuario, fecha y nota.
  - Confirmar que `distribuidor` no ve botón para revertir una solicitud **Finalizada**, mientras que `administrator` sí puede usar **Revertir a en proceso**.

### 7.3 Simulación opcional de estado `en_revision` (Discrepancia de monto)
```bash
# Simular respuesta de pasarela con monto distinto al esperado
vendor/drush/drush/drush state:set rtm_core.fake_gateway.outcome en_revision
```
- [ ] Crear un pago **Prepago** y completarlo en `FakeGateway` -> el pago debe quedar en estado **En revisión** y la solicitud **no** debe pasar a `Pagada`.
- [ ] Como `distribuidor`, abrir `/pagos/{id}`, entrar a **Resolver revisión** (`/pagos/{id}/resolver`) y aprobar o rechazar con motivo.
- [ ] Al terminar, restaurar `FakeGateway` a aprobación normal:
  ```bash
  vendor/drush/drush/drush state:set rtm_core.fake_gateway.outcome aprobado
  ```
