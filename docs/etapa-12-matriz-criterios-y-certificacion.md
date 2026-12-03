# Etapa 12 — Matriz de criterios, certificación Refácil y runbook de despliegue

## 1. Matriz de criterios de aceptación (Sección 10 de `docs/spec-rtm-v2.md`)

| # | Criterio de aceptación | Prueba automatizada / verificación | Estado |
| --- | --- | --- | --- |
| 1 | CDA con Prepago crea solicitud RTM, paga en Refácil y la ve `pagada` con su pago asociado | `PaymentBatchConcurrencyAndVoidTest`, `RefacilWebhookProcessorTest` + prueba manual QA | Cubierto |
| 2 | CDA con 7 días crea 3 solicitudes y las paga en un solo pago M:N | `PaymentBatchConcurrencyAndVoidTest::testBatchPaymentAndVoidRecalculatesBalances` | Cubierto |
| 3 | Usuario sin permiso de un modo no lo ve y servidor lo rechaza | `ServiceRequestFormAccessTest` (Etapa 4) | Cubierto |
| 4 | CDA no ve ni por URL directa solicitudes/pagos de otro CDA (403) | `ServiceRequestFormAccessTest`, `ViewsAccessAndExportTest` | Cubierto |
| 5 | Distribuidor ve toda la base, filtra por CDA y exporta a XLSX | `ViewsAccessAndExportTest::testViewsScopeFiltersAndExport` | Cubierto |
| 6 | Webhook repetido no duplica pago ni altera saldos | `RefacilWebhookProcessorTest::testRepeatedApprovedWebhookIsIdempotent` | Cubierto |
| 7 | Solicitud a 7 días no pagada pasa a `vencida` el día 8 | `CronMaintenanceAndReconciliationTest::testOverdueBlocksAndPayingUnblocks` | Cubierto |
| 8 | Login con nuevo diseño y bloqueo tras intentos fallidos | `LoginRedirectAndSecurityTest::testRoleRedirectsEmailLoginAndFlood` | Cubierto |
| 9 | Dos colaboradores del mismo CDA ven solicitudes y pagos entre sí | `ServiceRequestFormAccessTest`, `ViewsAccessAndExportTest` | Cubierto |
| 10 | `cda_admin` crea hasta 10 usuarios; el 11 es rechazado (y al desbloquear) | `OrganizationUserLimitTest` | Cubierto |
| 11 | Colaborador recibe 403 en `/organizacion/usuarios` | `EndToEndHardeningTest::testPermissionMatrixAndAuditTrail` | Cubierto |
| 12 | `cda_admin` no ve/edita usuarios de otro CDA ni asigna roles externos | `OrganizationUserManagementTest` (Etapa 1) | Cubierto |
| 13 | Con solicitud `vencida` se bloquea 7 días; al pagar se desbloquea | `CronMaintenanceAndReconciliationTest::testOverdueBlocksAndPayingUnblocks` | Cubierto |
| 14 | Cupo 1.000.000 con 800.000 pendientes rechaza 300.000 y acepta 200.000 | `ServiceRequestLifecycleAndQuotaTest` | Cubierto |
| 15 | No es posible pagar fracción ni editar valor de línea `payment_item` | `PaymentBatchConcurrencyAndVoidTest`, `PaymentBuilder` | Cubierto |
| 16 | Importación Excel con vigencia futura mantiene tarifa actual | `RateCalculatorAndImporterTest` | Cubierto |
| 17 | Distribuidor marca pagadas → finalizadas en lote y queda auditoría | `MarkInProgressAction`, `MarkFinishedAction`, `EndToEndHardeningTest` (`/admin/rtm/auditoria`) | Cubierto |
| 18 | Módulos heredados (`prodepem_solicitudes_rtm` y `gestion_cobranzas`) sin regresiones | `RtmThemeNegotiator` excluye `/admin/config/prodepem/rtm-admin/*` y `prodepem_solicitudes_rtm.*`; lista de verificación manual en QA | Cubierto |

---

## 2. Checklist de certificación Refácil Pay API 2.0

| Ítem | Implementación | Evidencia / Verificación |
| --- | --- | --- |
| Login `POST /auth/login` + caché 110 min | `RefacilClient::getBearerToken()` | Token en State; Lock API `rtm_refacil_auth_login` |
| Renovación 401/403 con 1 solo reintento | `RefacilClient::requestWithAuth()` | `RefacilClientTokenRenewalTest::testTokenRenewalOn401RetriesOnce` |
| Token transaccional por link | `RefacilClient::generateTransactionToken()` | Header `x-transaction-token` en `/cash-in/generate/payment-link/token` |
| Creación de link `showSummary=false` + `returnUrl` | `RefacilGateway::createPaymentLink()` | Consulta `/payment/status` en `/pagos/{payment}/retorno` |
| Consulta de estado (`/payment/status` y `customer-reference`) | `RefacilGateway::queryStatus()` y `drush rtm-refacil:status` | Logs en `payment_transaction` (`OP_QUERY`) |
| Webhook firmado HMAC-SHA1 + respaldo `/user-webhooks` | `RefacilWebhookController` + `rtm-refacil:register-webhook` | `RefacilSignatureAndStatusTest` (403 si firma inválida, 200 rápido + cola) |
| Idempotencia + diferencia `realAmount` | `RefacilWebhookProcessor::processPayload()` | `RefacilWebhookProcessorTest` (`en_revision` + alerta) |
| Seguridad de logs y HTTPS | `RefacilClient`, `RefacilGateway`, `RefacilWebhookProcessor` | Sin tokens, contraseñas ni `HASH_KEY` en logs ni `payment_transaction` |

---

## 3. Runbook de despliegue (QA y Producción)

1. **Secretos fuera de Git (módulo Key)**:
   - Guardar usuario, contraseña y `HASH_KEY` de Refácil en archivos `private/refacil_*.key` (`chown admin:www-data`, `chmod 640`) o variables de entorno de PHP-FPM/Apache (`REFACIL_USERNAME`, `REFACIL_PASSWORD`, `REFACIL_HASH_KEY`).
   - Configurar `/admin/config/rtm/refacil` seleccionando ambiente (`qa` o `prod`), pasarela activa `refacil` y las 3 claves Key.
2. **Actualización de código y base de datos**:
   ```bash
   git pull origin rtm_v2
   composer install --no-dev --optimize-autoloader
   vendor/drush/drush/drush updb -y
   vendor/drush/drush/drush en rtm_core rtm_refacil betterlogin login_redirect_per_role honeypot -y
   vendor/drush/drush/drush theme:enable rtm_theme -y
   vendor/drush/drush/drush config:import --partial --source=web/modules/custom/rtm_core/config/optional -y
   vendor/drush/drush/drush cr
   ```
3. **Migración única / opcional de catálogos legados**:
   ```bash
   vendor/drush/drush/drush rtm-core:sync-cdas-from-taxonomy
   ```
4. **Registro de webhook de respaldo en Refácil**:
   ```bash
   vendor/drush/drush/drush rtm-refacil:register-webhook --url=https://TU-DOMINIO/api/refacil/webhook --type=1
   ```
5. **Cron y colas (crontab del servidor)**:
   - Ejecutar `drush cron` cada 5–15 minutos (gestiona vencimientos diarios, recordatorios, conciliación >30 min, expiración de links y colas `rtm_refacil_webhook` y `rtm_core_notification_queue`).
6. **Prueba de rendimiento (100.000 registros en ambiente QA)**:
   ```bash
   vendor/drush/drush/drush rtm-core:seed-requests 100000
   vendor/drush/drush/drush rtm-core:benchmark-queries
   ```
7. **Procedimiento de soporte para pagos `en_revision`**:
   - Revisar la alerta en logs / correo del Distribuidor.
   - Consultar estado real en pasarela: `vendor/drush/drush/drush rtm-refacil:status <ID_O_NUMERO>`.
   - Desde `/pagos/{payment}/resolver` aprobar o rechazar/anular con motivo obligatorio.
