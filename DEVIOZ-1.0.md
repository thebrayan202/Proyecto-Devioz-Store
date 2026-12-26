# Devioz Store 1.0 para XAMPP

## Instalador para una copia existente en Mac

Descarga el ZIP de la rama devioz-1.0-xampp en Descargas y descomprímelo. Abre Terminal y escribe `bash ` con un espacio al final. Arrastra ACTUALIZAR_DEVIOZ.command a la ventana y pulsa Enter. El instalador revisa la versión anterior, guarda una copia del código en ~/Devioz-Respaldos y conserva los archivos de configuración de conexión y las imágenes. No ejecuta SQL. Si detecta una modificación local en un archivo que necesita sustituir, se detiene antes de instalar. La ruta esperada es /Applications/XAMPP/xamppfiles/htdocs/stockflow.

Si aparece el mensaje de conexión con MySQL, usa XAMPP Manager, Manage Servers, MySQL Database, Start. Comprueba que quede en Running. Si no inicia, revisa el registro de MySQL. No vuelvas a instalar la base para solucionar un fallo de arranque.

## Actualización manual y respaldo

1. Conserva una copia de la carpeta actual y exporta tu base en phpMyAdmin. Desde la raíz de la tienda también puedes ejecutar `bash tools/respaldo-mac.sh`. Guarda una copia de MySQL y de las imágenes en ~/Devioz-Respaldos y comprueba que el archivo se pueda abrir. Utiliza la configuración de cliente MySQL para la contraseña. Si tu base no usa el nombre predeterminado, define DB_NAME.
2. Para una instalación que ya tenga el esquema completo 11604 con Plin, actualiza solo el código cambiado. Conserva config/database.php, tus imágenes, los ajustes locales y cualquier regla propia de Apache. **No importes el SQL de instalación completa sobre una tienda existente. Elimina la base anterior.**
3. En una instalación antigua comprueba en phpMyAdmin que existan uploaded_media, stock_reservations, yape_order_item_components y culqi_payment_events y que yape_orders.metodo_pago admita plin y tarjeta. Solo si falta la actualización de Plin y la base ya tiene el esquema de pedidos, revisa database/upgrade_plin_checkout.sql antes de ejecutarla. Se comprobó la sintaxis de los cambios en PHP 8.0.28 y se ejecutaron las pruebas en PHP 8.4. Se requieren PDO MySQL, mbstring y Fileinfo.
4. Inicia Apache y MySQL en XAMPP. Abre [la tienda local](http://localhost/stockflow/) y [el panel](http://localhost/stockflow/login.php). Si aparece 403 revisa la ruta, el índice, los permisos de lectura y el registro de Apache en xamppfiles/logs/error_log. El dominio público necesita un despliegue independiente.
5. En Todos los productos verifica costo, precio, foto y stock físico de cada artículo a la venta. Revisa también los límites de combos. Los 11 604 registros importados son referencias. Evita publicar existencias sin verificar.
6. En Centro de pagos configura por separado el titular, teléfono y QR de cada billetera. Prueba copiar el número y escanear el QR correspondiente. Antes de aprobar un pedido verifica el abono en tu aplicación. Una captura por sí sola no confirma el ingreso.

## Tarjeta opcional

La tarjeta queda oculta sin cURL y llaves compatibles. Usa CULQI_MODE=test y las variables CULQI_PUBLIC_KEY y CULQI_PRIVATE_KEY en el entorno de Apache. Conserva las llaves fuera de la carpeta pública y del repositorio. Reinicia Apache. Usa únicamente datos de prueba en la integración de [Checkout v4](https://docs.culqi.com/es/documentacion/checkout/v4) y [Cargos](https://apidocs.culqi.com/).

El formulario de Culqi emite un token. El servidor vuelve a calcular el total en céntimos y guarda la reserva antes de solicitar el cargo. Un rechazo explícito de tarjeta devuelve el inventario. Si la respuesta se pierde, exige autenticación adicional o resulta incompatible, el pedido permanece pendiente. Esta versión no completa retos 3DS ni usa notificaciones externas para autorizar pedidos. No habilites cobros reales hasta validar la integración en el entorno de pruebas del comercio.

Para conciliar un pedido pendiente, comprueba la operación en el panel del mismo ambiente. Después de cinco minutos, con las mismas variables de entorno disponibles en la terminal, ejecuta `/Applications/XAMPP/xamppfiles/bin/php tools/conciliar.php CODIGO_PEDIDO ID_CARGO`. Se consulta el cargo sin reenviarlo. Se verifican pedido, moneda, importe y resultado antes de aprobar. Si el proveedor confirma de forma definitiva que no hubo cargo, usa `/Applications/XAMPP/xamppfiles/bin/php tools/conciliar.php CODIGO_PEDIDO --rechazo-confirmado CODIGO_PEDIDO` para liberar la reserva. No uses esta opción ante una demora.

## Verificación

En una base de prueba comprueba recojo, delivery, vuelto, cambio de precio, stock insuficiente, aprobación de Yape, rechazo de un combo de Plin y devolución de todas sus unidades. Verifica que los comprobantes nuevos solo se abran con sesión autorizada. Las capturas antiguas en disco conservan su ubicación. El script de respaldo es manual y no programa tareas en tu Mac.

Para las pruebas del repositorio, desde la raíz ejecuta `node --test tests/*.cjs` y `for f in tests/*php; do php -d zend.assertions=1 "$f" || break; done` sin llaves de pago reales.
