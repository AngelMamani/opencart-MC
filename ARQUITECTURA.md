# Arquitectura de software de OpenCart 4.1.0.4

OpenCart 4.1.0.4 es una aplicación **monolítica** organizada con el patrón **MVC-L**: Modelo, Vista, Controlador y un cuarto bloque de **Language** (textos). Todo corre en un solo programa PHP, servido por Apache y guardado en MariaDB.

La tienda está en `http://localhost/opencart/`. El código vive en `C:\xampp\htdocs\opencart` y también se abre desde la carpeta `opencart` de este proyecto.

## Cómo está repartido

Hay dos aplicaciones que comparten el mismo núcleo:

| Parte | Carpeta | Qué hace |
|---|---|---|
| Tienda | `catalog/` | Lo que ve el cliente |
| Administración | `admin/` | El panel de administración |
| Núcleo | `system/` | El motor: enrutador, controladores, modelos, eventos |
| Extensiones | `extension/` | Módulos de pago, envío y temas |
| Datos | base `opencart` | Productos, pedidos y clientes |

Dentro de cada aplicación se repite la misma forma:

- `controller/` decide qué hacer.
- `model/` habla con la base de datos.
- `view/template/` son plantillas **Twig** (el HTML).
- `language/` son los textos de la interfaz.

La página de inicio lo muestra directo: el controlador arma los bloques y le pasa los datos a la vista.

```php
public function index(): void {
    $data['header'] = $this->load->controller('common/header');
    $this->response->setOutput($this->load->view('common/home', $data));
}
```

Archivo: `opencart/catalog/controller/common/home.php`.

El modelo de producto solo consulta tablas (`oc_product`, descuentos, reseñas). No pinta HTML. Archivo: `opencart/catalog/model/catalog/product.php`.

## Qué pasa cuando se abre la tienda

1. El navegador pide `http://localhost/opencart/`.
2. Apache entrega todo a un solo archivo, `index.php`. Ese es el **Front Controller**: una sola puerta de entrada.
3. `index.php` carga `config.php` y el motor en `system/framework.php`.
4. La ruta sale del parámetro `route`. Si no viene ninguna, usa la de inicio (`common/home`).
5. El controlador pide datos al modelo, el modelo consulta MariaDB y el controlador manda el resultado a una plantilla Twig.
6. Apache devuelve el HTML ya armado. La página se genera en el servidor.

Eso es una arquitectura de **tres capas**:

- Presentación: plantillas Twig.
- Lógica: controladores.
- Datos: modelos y MariaDB.

## Patrones del motor

### Registro (service locator)

En `system/engine/registry.php` se guardan los servicios compartidos: base de datos, sesión, configuración y caché. El controlador no los crea; los pide con `$this->config`, `$this->load` y `$this->db`.

### Eventos

Antes y después de cada controlador, `system/framework.php` dispara `controller/.../before` y `controller/.../after`. Las extensiones se enganchan ahí sin reescribir el núcleo. Por eso un método de pago o un tema vive en `extension/` y no dentro de `catalog/controller`.
