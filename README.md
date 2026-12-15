# Project Tree – plugin para GLPI 11

Muestra los proyectos de GLPI como un **árbol de padres e hijos**, para ver de un vistazo cómo se organizan.

La jerarquía es la de GLPI: el campo **Proyecto padre** de cada proyecto. El plugin solo lee ese campo: no crea tablas ni guarda datos.

## Qué añade

- **Herramientas > Árbol de proyectos**: todos los proyectos que el usuario puede ver, en forma de árbol.
  - Flecha para plegar o desplegar los subproyectos (**Mayús+clic**: toda la rama).
  - **Desplegar todo** / **Plegar todo**.
  - Búsqueda por nombre, código o responsable (sin distinguir mayúsculas ni tildes). Los proyectos que coinciden se resaltan y sus padres se abren para que se vea dónde están. **Esc** borra la búsqueda.
  - **Ocultar finalizados**: oculta los proyectos con un estado marcado como finalizado. Un padre finalizado sigue visible si tiene hijos sin finalizar.
  - Columnas: código, estado (con su color), prioridad, responsable (nombre y apellidos), avance, inicio y fin previstos (en rojo si el proyecto va retrasado) y entidad (en modo multientidad).
  - Menú **Columnas** para mostrar u ocultar cada columna y añadir otras ocultas por defecto: tipo, inicio real, fin real y última modificación. **Columnas por defecto** vuelve a las de siempre. El navegador recuerda la elección, que vale para la página y para la pestaña, y el PDF imprime las mismas columnas.
  - El navegador recuerda qué ramas estaban abiertas y el interruptor de finalizados.
  - **Arrastrar y soltar**: con el asa ⋮⋮ que aparece al pasar el ratón, un proyecto se arrastra sobre otro para convertirlo en su subproyecto (con toda su rama). Al arrastrar aparece arriba la zona «Soltar aquí» para dejarlo como proyecto principal, sin padre. Una carpeta cerrada se abre si se mantiene el proyecto encima. Pide confirmación, comprueba el permiso de modificación del proyecto e impide meter un proyecto dentro de su propia rama; el cambio se guarda como desde el formulario (histórico incluido). Solo para usuarios con permiso para modificar proyectos.
  - **Imprimir**: informe PDF (A4 horizontal, A4 vertical o A3 horizontal) con lo que se ve en pantalla: búsqueda, finalizados ocultos y ramas plegadas. Los subproyectos van sangrados, los padres en negrita con su número de subproyectos y los proyectos raíz sombreados. Cada proyecto raíz empieza en una página nueva. Un proyecto con sus subproyectos no se corta entre páginas: si no cabe en lo que queda, pasa entero a la siguiente (solo se reparte si ocupa más de una página, y entonces se agrupa igual por cada subproyecto). La cabecera de la tabla se repite en cada página. La prioridad muy alta sale con fondo rojo y la alta con fondo amarillo. Sin filtros y con todo desplegado se imprime el árbol completo.
- **Pestaña «Árbol de proyectos»** en la ficha de un proyecto que tiene padre o hijos: toda su familia, con el proyecto actual resaltado. También se puede imprimir.
- Botón **Vista en árbol** en la lista estándar de proyectos (Herramientas > Proyectos).
- **Prioridad vacía** en el formulario de proyecto: el desplegable de prioridad tiene una primera opción «-----» (se guarda como 0) para dejar el proyecto sin prioridad.

## Permisos y visibilidad

Se usa el derecho **Proyecto** de GLPI:

- Con «Ver todos», se ven todos los proyectos de las entidades activas.
- Si no, solo los que el usuario dirige o en cuyo equipo está, igual que en la lista de proyectos.

Si el padre de un proyecto no es visible para el usuario, el proyecto aparece en el primer nivel. No se muestran los proyectos en la papelera ni las plantillas.

## Requisitos

- GLPI 11.0.x
- PHP 8.2 o superior

## Instalación

Copiar la carpeta en `plugins/projecttree` de GLPI y, en **Configuración > Plugins**, instalar y activar «Project Tree».

Con el script de despliegue (rsync por SSH):

```bash
./deploy.sh --dry-run   # ver qué se copiaría
./deploy.sh --install   # copiar, instalar y activar
```

Variables: `DEPLOY_HOST` (por defecto `root@info`), `GLPI_DIR` (por defecto `/var/www/html/glpi`), `GLPI_ADMIN`.

## Estructura

| Ruta | Contenido |
|------|-----------|
| `setup.php` | Versión, menú, pestaña y ficheros JS/CSS |
| `hook.php` | Instalación y desinstalación (no hay nada que crear) |
| `src/ProjectTree.php` | Consulta de proyectos, construcción del árbol, pestaña |
| `front/projecttree.php` | Página Herramientas > Árbol de proyectos e informe PDF (`?export=pdf`) |
| `templates/tree.html.twig` | Tabla del árbol |
| `ajax/move.php` | Cambio de proyecto padre (arrastrar y soltar) |
| `public/js/projecttree.js` | Plegar/desplegar, búsqueda, arrastrar y soltar, PDF, botón en la lista de proyectos |
| `public/css/projecttree.css` | Estilos del árbol |
| `locales/` | Traducción al español |

Tras cambiar `locales/es_ES.po`, regenerar el `.mo`:

```bash
msgfmt -o locales/es_ES.mo locales/es_ES.po
```

## Licencia

MIT, ver [LICENSE](LICENSE).
