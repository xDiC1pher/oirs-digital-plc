/*
 * Lógica cliente modular del módulo OIRS Digital - Salud Padre Las Casas.
 * Comunicación AJAX con WP REST API (/wp-json/oirs/v1/) y construcción segura del DOM.
 */

(function () {
    'use strict';

    var config = window.OIRS_CONFIG || {};
    var restBase = (config.restUrl || '/wp-json/oirs/v1/').replace(/\/?$/, '/');

    /* Decodifica entidades básicas escapadas por servidor para mostrar texto limpio vía textContent. */
    function textoSeguro(valor) {
        if (valor === null || valor === undefined) {
            return '';
        }
        return String(valor)
            .replace(/&amp;/g, '&')
            .replace(/&lt;/g, '<')
            .replace(/&gt;/g, '>')
            .replace(/&quot;/g, '"')
            .replace(/&#039;/g, "'");
    }

    /* Vacía un nodo DOM sin utilizar innerHTML. */
    function limpiarNodo(nodo) {
        if (!nodo) {
            return;
        }
        while (nodo.firstChild) {
            nodo.removeChild(nodo.firstChild);
        }
    }

    /* Crea un elemento DOM con clase y texto seguro opcionales. */
    function crearElemento(etiqueta, clase, texto) {
        var el = document.createElement(etiqueta);
        if (clase) {
            el.className = clase;
        }
        if (texto !== undefined && texto !== null) {
            el.textContent = textoSeguro(texto);
        }
        return el;
    }

    /* Muestra un mensaje de alerta estilizado dentro de un contenedor específico. */
    function mostrarAlerta(elemento, tipo, mensaje) {
        if (!elemento) {
            return;
        }
        elemento.className = 'oirs-alert ' + (tipo === 'success' ? 'oirs-alert-success' : 'oirs-alert-error');
        elemento.textContent = textoSeguro(mensaje);
    }

    /* Oculta un contenedor de alerta. */
    function ocultarAlerta(elemento) {
        if (!elemento) {
            return;
        }
        elemento.className = 'oirs-alert oirs-hidden';
        elemento.textContent = '';
    }

    /* Ejecuta una petición fetch hacia la WP REST API manejando errores HTTP 400/403/500. */
    function apiFetch(ruta, opciones) {
        var opts = opciones || {};
        var headers = Object.assign({ 'Accept': 'application/json' }, opts.headers || {});

        if (opts.usePublicNonce) {
            headers['X-OIRS-Nonce'] = config.publicNonce || '';
            /* Corrección DEF-API-01: preserva la sesión autenticada en WP REST para validar X-OIRS-Nonce sin degradar a usuario anónimo. */
            var sesionActiva = (config.isLoggedIn === true || config.isLoggedIn === '1' || config.isLoggedIn === 1);
            if (sesionActiva && config.wpRestNonce) {
                headers['X-WP-Nonce'] = config.wpRestNonce;
            }
        }
        if (opts.useWpNonce) {
            headers['X-WP-Nonce'] = config.wpRestNonce || '';
        }
        if (opts.body && !headers['Content-Type']) {
            headers['Content-Type'] = 'application/json';
        }

        return fetch(restBase + ruta.replace(/^\//, ''), {
            method: opts.method || 'GET',
            credentials: 'same-origin',
            headers: headers,
            body: opts.body ? JSON.stringify(opts.body) : undefined
        }).then(function (response) {
            return response.json().catch(function () {
                return {};
            }).then(function (data) {
                if (!response.ok) {
                    var err = new Error(
                        (data && data.message)
                            ? textoSeguro(data.message)
                            : 'Error al procesar la solicitud (HTTP ' + response.status + ').'
                    );
                    err.status = response.status;
                    err.data = data;
                    throw err;
                }
                return data;
            });
        });
    }

    /* Sincroniza selectores de CESFAM públicos desde GET /oirs/v1/cesfam si están vacíos. */
    function cargarCesfamsSiFaltan() {
        var selectores = document.querySelectorAll('select[data-oirs-cesfam-select="1"]');
        if (!selectores.length) {
            return;
        }

        var requiereCarga = false;
        selectores.forEach(function (sel) {
            if (sel.options.length <= 1) {
                requiereCarga = true;
            }
        });

        if (!requiereCarga) {
            return;
        }

        apiFetch('cesfam', { method: 'GET' }).then(function (respuesta) {
            var lista = (respuesta && Array.isArray(respuesta.cesfam)) ? respuesta.cesfam : [];
            selectores.forEach(function (sel) {
                if (sel.options.length > 1) {
                    return;
                }
                lista.forEach(function (item) {
                    var opt = document.createElement('option');
                    opt.value = String(item.id_cesfam);
                    opt.textContent = textoSeguro(item.nombre);
                    sel.appendChild(opt);
                });
            });
        }).catch(function () {
            /* Mantiene las opciones ya renderizadas por el servidor en caso de falla de red. */
        });
    }

    /* Valida formato visual básico de RUT si el ciudadano decide ingresarlo. */
    function rutVisualValido(valor) {
        var limpio = valor.trim().toUpperCase().replace(/\./g, '').replace(/\s+/g, '');
        if (!limpio) {
            return true;
        }
        return /^[1-9][0-9]{5,7}-?[0-9K]$/.test(limpio);
    }

    /* Inicializa la vista del Formulario RSC ([oirs_formulario_rsc]). */
    function inicializarFormularioRSC() {
        var form = document.getElementById('oirs-form-rsc');
        if (!form) {
            return;
        }

        var btnLimpiar = document.getElementById('oirs-rsc-limpiar');
        var btnEnviar = document.getElementById('oirs-rsc-enviar');
        var alerta = document.getElementById('oirs-rsc-alert');
        var modal = document.getElementById('oirs-modal-confirmacion');
        var folioEl = document.getElementById('oirs-modal-folio');
        var avisoAnonimo = document.getElementById('oirs-modal-aviso-anonimo');
        var btnNueva = document.getElementById('oirs-modal-nueva');

        function limpiarEstadosInvalidos() {
            form.querySelectorAll('.is-invalid').forEach(function (campo) {
                campo.classList.remove('is-invalid');
            });
        }

        function resetearFormulario() {
            form.reset();
            limpiarEstadosInvalidos();
            ocultarAlerta(alerta);
        }

        if (btnLimpiar) {
            btnLimpiar.addEventListener('click', function () {
                resetearFormulario();
            });
        }

        if (btnNueva && modal) {
            btnNueva.addEventListener('click', function () {
                modal.classList.add('oirs-hidden');
                resetearFormulario();
                var primerCampo = document.getElementById('oirs-rut');
                if (primerCampo) {
                    primerCampo.focus();
                }
            });
        }

        form.addEventListener('submit', function (event) {
            event.preventDefault();
            limpiarEstadosInvalidos();
            ocultarAlerta(alerta);

            var campoRut = document.getElementById('oirs-rut');
            var campoNombre = document.getElementById('oirs-nombre');
            var campoTel = document.getElementById('oirs-telefono');
            var campoCorreo = document.getElementById('oirs-correo');
            var campoCesfam = document.getElementById('oirs-cesfam');
            var campoTipo = document.getElementById('oirs-tipo');
            var campoMotivo = document.getElementById('oirs-motivo');

            var errores = [];

            if (!campoNombre.value.trim()) {
                campoNombre.classList.add('is-invalid');
                errores.push('Ingrese su nombre completo o seudónimo.');
            }
            if (!campoCesfam.value) {
                campoCesfam.classList.add('is-invalid');
                errores.push('Seleccione un establecimiento (CESFAM).');
            }
            if (!campoTipo.value) {
                campoTipo.classList.add('is-invalid');
                errores.push('Seleccione el tipo de solicitud.');
            }
            if (!campoMotivo.value.trim()) {
                campoMotivo.classList.add('is-invalid');
                errores.push('Describa la situación en el campo motivo.');
            }
            if (campoRut.value.trim() && !rutVisualValido(campoRut.value)) {
                campoRut.classList.add('is-invalid');
                errores.push('El formato del RUT no es válido (ej. 12345678-9).');
            }

            if (errores.length > 0) {
                mostrarAlerta(alerta, 'error', errores.join(' '));
                return;
            }

            btnEnviar.disabled = true;
            btnEnviar.textContent = 'Enviando...';

            var payload = {
                rut_ciudadano: campoRut.value.trim(),
                nombre_ciudadano: campoNombre.value.trim(),
                telefono: campoTel.value.trim(),
                correo: campoCorreo.value.trim(),
                id_cesfam: parseInt(campoCesfam.value, 10),
                tipo_solicitud: campoTipo.value,
                motivo: campoMotivo.value.trim()
            };

            apiFetch('folios', {
                method: 'POST',
                usePublicNonce: true,
                body: payload
            }).then(function (data) {
                if (folioEl) {
                    folioEl.textContent = textoSeguro(data.id_folio || '');
                }
                if (avisoAnonimo) {
                    if (data.seguimiento_disponible === false) {
                        avisoAnonimo.classList.remove('oirs-hidden');
                    } else {
                        avisoAnonimo.classList.add('oirs-hidden');
                    }
                }
                if (modal) {
                    modal.classList.remove('oirs-hidden');
                }
            }).catch(function (error) {
                mostrarAlerta(alerta, 'error', error.message);
            }).finally(function () {
                btnEnviar.disabled = false;
                btnEnviar.textContent = 'Enviar Solicitud';
            });
        });
    }

    /* Inicializa la vista de Encuesta Anónima ([oirs_encuesta_anonima]). */
    function inicializarEncuestaAnonima() {
        var form = document.getElementById('oirs-form-encuesta');
        if (!form) {
            return;
        }

        var estrellas = form.querySelectorAll('.oirs-star-btn');
        var inputCalificacion = document.getElementById('oirs-enc-calificacion');
        var labelEstrellas = document.getElementById('oirs-stars-texto');
        var btnLimpiar = document.getElementById('oirs-enc-limpiar');
        var btnEnviar = document.getElementById('oirs-enc-enviar');
        var alerta = document.getElementById('oirs-enc-alert');
        var panelExito = document.getElementById('oirs-enc-exito');
        var btnOtra = document.getElementById('oirs-enc-otra');

        function actualizarEstrellas(valor, esHover) {
            estrellas.forEach(function (btn) {
                var num = parseInt(btn.getAttribute('data-star-value'), 10);
                if (esHover) {
                    btn.classList.toggle('is-hover', num <= valor);
                } else {
                    btn.classList.remove('is-hover');
                    btn.classList.toggle('is-selected', num <= valor);
                    btn.setAttribute('aria-checked', num === valor ? 'true' : 'false');
                }
            });

            if (!esHover && labelEstrellas) {
                labelEstrellas.textContent = valor > 0
                    ? valor + ' de 5 estrellas'
                    : 'Seleccione de 1 a 5 estrellas';
            }
        }

        estrellas.forEach(function (btn) {
            var val = parseInt(btn.getAttribute('data-star-value'), 10);

            btn.addEventListener('click', function () {
                inputCalificacion.value = String(val);
                actualizarEstrellas(val, false);
            });

            btn.addEventListener('mouseenter', function () {
                actualizarEstrellas(val, true);
            });

            btn.addEventListener('mouseleave', function () {
                var actual = parseInt(inputCalificacion.value || '0', 10);
                actualizarEstrellas(actual, false);
            });
        });

        function resetearEncuesta() {
            form.reset();
            inputCalificacion.value = '';
            actualizarEstrellas(0, false);
            form.querySelectorAll('.is-invalid').forEach(function (el) {
                el.classList.remove('is-invalid');
            });
            ocultarAlerta(alerta);
        }

        if (btnLimpiar) {
            btnLimpiar.addEventListener('click', resetearEncuesta);
        }

        if (btnOtra) {
            btnOtra.addEventListener('click', function () {
                panelExito.classList.add('oirs-hidden');
                form.classList.remove('oirs-hidden');
                resetearEncuesta();
            });
        }

        form.addEventListener('submit', function (event) {
            event.preventDefault();
            ocultarAlerta(alerta);
            form.querySelectorAll('.is-invalid').forEach(function (el) {
                el.classList.remove('is-invalid');
            });

            var campoCesfam = document.getElementById('oirs-enc-cesfam');
            var campoComentario = document.getElementById('oirs-enc-comentario');
            var calificacion = parseInt(inputCalificacion.value || '0', 10);
            var radioEspera = form.querySelector('input[name="tiempo_espera_adecuado"]:checked');

            var errores = [];
            if (!campoCesfam.value) {
                campoCesfam.classList.add('is-invalid');
                errores.push('Seleccione el establecimiento visitado.');
            }
            if (calificacion < 1 || calificacion > 5) {
                errores.push('Seleccione una calificación de 1 a 5 estrellas.');
            }
            if (!radioEspera) {
                errores.push('Indique si el tiempo de espera fue adecuado.');
            }

            if (errores.length > 0) {
                mostrarAlerta(alerta, 'error', errores.join(' '));
                return;
            }

            btnEnviar.disabled = true;
            btnEnviar.textContent = 'Enviando...';

            apiFetch('encuestas', {
                method: 'POST',
                usePublicNonce: true,
                body: {
                    id_cesfam: parseInt(campoCesfam.value, 10),
                    calificacion: calificacion,
                    tiempo_espera_adecuado: parseInt(radioEspera.value, 10),
                    comentario: campoComentario.value.trim()
                }
            }).then(function () {
                form.classList.add('oirs-hidden');
                panelExito.classList.remove('oirs-hidden');
            }).catch(function (error) {
                mostrarAlerta(alerta, 'error', error.message);
            }).finally(function () {
                btnEnviar.disabled = false;
                btnEnviar.textContent = 'Enviar Encuesta';
            });
        });
    }

    /* Genera el badge CSS correspondiente al tipo de solicitud. */
    function crearBadgeTipo(tipo) {
        var limpio = textoSeguro(tipo);
        var slug = limpio.toLowerCase().replace(/[^a-z]/g, '');
        var textoVisible = (slug === 'felicitacion') ? 'Felicitación' : limpio;
        return crearElemento('span', 'oirs-badge oirs-badge-tipo-' + slug, textoVisible);
    }

    /* Genera el badge CSS correspondiente al estado del folio. */
    function crearBadgeEstado(estado) {
        var limpio = textoSeguro(estado);
        var slug = limpio.toLowerCase().replace(/\s+/g, '-');
        return crearElemento('span', 'oirs-badge oirs-badge-estado-' + slug, limpio);
    }

    /* Genera el indicador visual SLA resaltando en rojo semántico #FF3B30 las alertas críticas. */
    function crearBadgeSLA(folio) {
        var dias = parseInt(folio.dias_habiles || 0, 10);
        var texto = dias + (dias === 1 ? ' día hábil' : ' días hábiles');
        var clase = 'oirs-sla-badge ';

        if (folio.vencido) {
            clase += 'oirs-sla-critical';
            texto += ' (Vencido)';
        } else if (folio.alerta_critica) {
            clase += 'oirs-sla-critical';
            texto += ' (Alerta SLA)';
        } else if (folio.nivel_sla === 'cumplido') {
            clase += 'oirs-sla-cumplido';
            texto += ' (Cumplido)';
        } else {
            clase += 'oirs-sla-normal';
        }

        return crearElemento('span', clase, texto);
    }

    /* Inicializa la vista de Bandeja Operativa ([oirs_bandeja_admin]). */
    function inicializarBandejaAdmin() {
        var tbody = document.getElementById('oirs-bandeja-tbody');
        if (!tbody) {
            return;
        }

        var filtroEstado = document.getElementById('oirs-filtro-estado');
        var filtroCesfam = document.getElementById('oirs-filtro-cesfam');
        var btnRefrescar = document.getElementById('oirs-btn-refrescar');
        var alertaBandeja = document.getElementById('oirs-bandeja-alert');
        var contadorPrioritarios = document.getElementById('oirs-contador-prioritarios');

        var modalDetalle = document.getElementById('oirs-modal-detalle');
        var btnCerrarModal = document.getElementById('oirs-detalle-cerrar');
        var tituloDetalle = document.getElementById('oirs-detalle-titulo');
        var subtituloDetalle = document.getElementById('oirs-detalle-subtitulo');
        var metaDetalle = document.getElementById('oirs-detalle-meta');
        var motivoDetalle = document.getElementById('oirs-detalle-motivo');
        var timelineDetalle = document.getElementById('oirs-detalle-timeline');
        var alertaDetalle = document.getElementById('oirs-detalle-alert');

        var formEstado = document.getElementById('oirs-form-estado');
        var inputFolioId = document.getElementById('oirs-estado-folio-id');
        var selectEstado = document.getElementById('oirs-estado-select');
        var textoRespuesta = document.getElementById('oirs-respuesta-texto');
        var btnGuardarEstado = document.getElementById('oirs-btn-guardar-estado');
        var avisoCerrado = document.getElementById('oirs-detalle-cerrado-aviso');
        var respuestaReadonly = document.getElementById('oirs-respuesta-readonly');

        function agregarMetaItem(contenedor, etiqueta, valor, nodoExtra) {
            var item = crearElemento('div', 'oirs-meta-item');
            item.appendChild(crearElemento('span', 'oirs-meta-label', etiqueta));
            if (nodoExtra) {
                item.appendChild(nodoExtra);
            } else {
                item.appendChild(crearElemento('span', 'oirs-meta-value', valor));
            }
            contenedor.appendChild(item);
        }

        function renderTimeline(eventos) {
            limpiarNodo(timelineDetalle);

            if (!Array.isArray(eventos) || !eventos.length) {
                timelineDetalle.appendChild(crearElemento('p', 'oirs-subtitle', 'Sin eventos de auditoría registrados.'));
                return;
            }

            eventos.forEach(function (ev) {
                var item = crearElemento('div', 'oirs-timeline-item');
                var head = crearElemento('div', 'oirs-timeline-head');
                head.appendChild(crearElemento('span', 'oirs-timeline-action', ev.accion || 'EVENTO'));
                head.appendChild(crearElemento('span', 'oirs-timeline-time', ev.timestamp || ''));
                item.appendChild(head);

                var infoResp = 'Responsable: ' + textoSeguro(ev.usuario_responsable || 'sistema') +
                    (ev.evento_id ? ' · ID: ' + textoSeguro(ev.evento_id) : '');
                item.appendChild(crearElemento('div', 'oirs-timeline-meta', infoResp));

                if (ev.detalles_snapshot && typeof ev.detalles_snapshot === 'object') {
                    var claves = Object.keys(ev.detalles_snapshot);
                    if (claves.length > 0) {
                        var tagsWrap = crearElemento('div', 'oirs-snapshot-tags');
                        claves.forEach(function (clave) {
                            var val = ev.detalles_snapshot[clave];
                            var valTexto = (typeof val === 'boolean') ? (val ? 'Sí' : 'No') : String(val);
                            tagsWrap.appendChild(
                                crearElemento('span', 'oirs-snapshot-tag', clave + ': ' + valTexto)
                            );
                        });
                        item.appendChild(tagsWrap);
                    }
                }

                timelineDetalle.appendChild(item);
            });
        }

        function poblarModalDetalle(folio) {
            tituloDetalle.textContent = 'Detalle de Folio ' + textoSeguro(folio.id_folio);
            subtituloDetalle.textContent = textoSeguro(folio.nombre_cesfam || '') +
                ' · Ingresado el ' + textoSeguro(folio.fecha_ingreso || '');

            limpiarNodo(metaDetalle);

            var esAnonimo = !folio.rut_ciudadano && !folio.telefono;
            var contactoTexto = esAnonimo
                ? 'Anónimo / Sin seguimiento'
                : (folio.rut_ciudadano ? textoSeguro(folio.rut_ciudadano) : 'RUT no indicado') +
                  (folio.telefono ? ' · Tel: ' + textoSeguro(folio.telefono) : '');

            agregarMetaItem(metaDetalle, 'Ciudadano', folio.nombre_ciudadano || '');
            agregarMetaItem(metaDetalle, 'Identificación / Seguimiento', contactoTexto);
            agregarMetaItem(metaDetalle, 'Correo Electrónico', folio.correo ? folio.correo : 'No informado');
            agregarMetaItem(metaDetalle, 'Tipo de Solicitud', '', crearBadgeTipo(folio.tipo_solicitud));
            agregarMetaItem(metaDetalle, 'Estado Actual', '', crearBadgeEstado(folio.estado));
            agregarMetaItem(metaDetalle, 'Indicador SLA', '', crearBadgeSLA(folio));

            motivoDetalle.textContent = textoSeguro(folio.motivo || '');

            if (formEstado && config.canManageCesfam) {
                var estaCerrado = textoSeguro(folio.estado) === 'Cerrado';
                inputFolioId.value = textoSeguro(folio.id_folio);
                selectEstado.value = textoSeguro(folio.estado);
                textoRespuesta.value = textoSeguro(folio.respuesta_certificada || '');

                selectEstado.disabled = estaCerrado;
                textoRespuesta.disabled = estaCerrado;
                btnGuardarEstado.disabled = estaCerrado;

                if (avisoCerrado) {
                    avisoCerrado.classList.toggle('oirs-hidden', !estaCerrado);
                }
            } else if (respuestaReadonly) {
                limpiarNodo(respuestaReadonly);
                respuestaReadonly.appendChild(crearElemento('span', 'oirs-meta-label', 'Respuesta Certificada Registrada:'));
                respuestaReadonly.appendChild(
                    crearElemento(
                        'p',
                        '',
                        folio.respuesta_certificada ? folio.respuesta_certificada : 'Sin respuesta certificada registrada todavía.'
                    )
                );
            }

            renderTimeline(folio.historial_eventos || []);
        }

        function abrirDetalleFolio(folioId) {
            ocultarAlerta(alertaDetalle);
            ocultarAlerta(alertaBandeja);

            apiFetch('folios/' + encodeURIComponent(folioId), {
                method: 'GET',
                useWpNonce: true
            }).then(function (folio) {
                poblarModalDetalle(folio);
                modalDetalle.classList.remove('oirs-hidden');
            }).catch(function (error) {
                mostrarAlerta(alertaBandeja, 'error', error.message);
            });
        }

        function cargarFolios() {
            ocultarAlerta(alertaBandeja);
            limpiarNodo(tbody);

            var filaCarga = document.createElement('tr');
            var tdCarga = crearElemento('td', 'oirs-table-empty', 'Cargando solicitudes...');
            tdCarga.colSpan = 7;
            filaCarga.appendChild(tdCarga);
            tbody.appendChild(filaCarga);

            var params = [];
            if (filtroEstado && filtroEstado.value) {
                params.push('estado=' + encodeURIComponent(filtroEstado.value));
            }
            if (filtroCesfam && filtroCesfam.value) {
                params.push('id_cesfam=' + encodeURIComponent(filtroCesfam.value));
            }
            var query = params.length ? '?' + params.join('&') : '';

            apiFetch('folios' + query, {
                method: 'GET',
                useWpNonce: true
            }).then(function (data) {
                var lista = (data && Array.isArray(data.folios)) ? data.folios : [];
                limpiarNodo(tbody);

                var prioritarios = 0;

                if (!lista.length) {
                    var trVacio = document.createElement('tr');
                    var tdVacio = crearElemento('td', 'oirs-table-empty', 'No se encontraron solicitudes para los filtros seleccionados.');
                    tdVacio.colSpan = 7;
                    trVacio.appendChild(tdVacio);
                    tbody.appendChild(trVacio);
                    if (contadorPrioritarios) {
                        contadorPrioritarios.textContent = '0';
                    }
                    return;
                }

                lista.forEach(function (folio) {
                    if (folio.alerta_critica || folio.vencido) {
                        prioritarios++;
                    }

                    var tr = document.createElement('tr');
                    if (folio.alerta_critica || folio.vencido) {
                        tr.classList.add('is-sla-critical');
                    }

                    var tdFolio = crearElemento('td', '');
                    tdFolio.setAttribute('data-label', 'Folio');
                    tdFolio.appendChild(crearElemento('strong', '', folio.id_folio));
                    tr.appendChild(tdFolio);

                    var tdFecha = crearElemento('td', '', folio.fecha_ingreso);
                    tdFecha.setAttribute('data-label', 'Fecha Ingreso');
                    tr.appendChild(tdFecha);

                    var tdCesfam = crearElemento('td', '', folio.nombre_cesfam || ('CESFAM #' + folio.id_cesfam));
                    tdCesfam.setAttribute('data-label', 'CESFAM');
                    tr.appendChild(tdCesfam);

                    var tdEstado = crearElemento('td', '');
                    tdEstado.setAttribute('data-label', 'Estado');
                    tdEstado.appendChild(crearBadgeEstado(folio.estado));
                    tr.appendChild(tdEstado);

                    var tdSla = crearElemento('td', '');
                    tdSla.setAttribute('data-label', 'SLA (Días hábiles)');
                    tdSla.appendChild(crearBadgeSLA(folio));
                    tr.appendChild(tdSla);

                    var tdTipo = crearElemento('td', '');
                    tdTipo.setAttribute('data-label', 'Tipo');
                    tdTipo.appendChild(crearBadgeTipo(folio.tipo_solicitud));
                    tr.appendChild(tdTipo);

                    var tdAccion = crearElemento('td', '');
                    tdAccion.setAttribute('data-label', 'Acciones');
                    var btnVer = crearElemento('button', 'oirs-btn oirs-btn-primary oirs-btn-sm', 'Ver detalle');
                    btnVer.type = 'button';
                    btnVer.addEventListener('click', function () {
                        abrirDetalleFolio(textoSeguro(folio.id_folio));
                    });
                    tdAccion.appendChild(btnVer);
                    tr.appendChild(tdAccion);

                    tbody.appendChild(tr);
                });

                if (contadorPrioritarios) {
                    contadorPrioritarios.textContent = String(prioritarios);
                }
            }).catch(function (error) {
                limpiarNodo(tbody);
                mostrarAlerta(alertaBandeja, 'error', error.message);
            });
        }

        if (filtroEstado) {
            filtroEstado.addEventListener('change', cargarFolios);
        }
        if (filtroCesfam) {
            filtroCesfam.addEventListener('change', cargarFolios);
        }
        if (btnRefrescar) {
            btnRefrescar.addEventListener('click', cargarFolios);
        }

        if (btnCerrarModal && modalDetalle) {
            btnCerrarModal.addEventListener('click', function () {
                modalDetalle.classList.add('oirs-hidden');
            });
            modalDetalle.addEventListener('click', function (event) {
                if (event.target === modalDetalle) {
                    modalDetalle.classList.add('oirs-hidden');
                }
            });
        }

        if (formEstado) {
            formEstado.addEventListener('submit', function (event) {
                event.preventDefault();
                ocultarAlerta(alertaDetalle);

                var folioId = inputFolioId.value;
                if (!folioId) {
                    return;
                }

                btnGuardarEstado.disabled = true;
                btnGuardarEstado.textContent = 'Guardando...';

                apiFetch('folios/' + encodeURIComponent(folioId) + '/estado', {
                    method: 'PUT',
                    useWpNonce: true,
                    body: {
                        estado: selectEstado.value,
                        respuesta_certificada: textoRespuesta.value.trim()
                    }
                }).then(function (respuesta) {
                    if (respuesta && respuesta.folio) {
                        poblarModalDetalle(respuesta.folio);
                    }
                    mostrarAlerta(alertaDetalle, 'success', (respuesta && respuesta.mensaje) || 'Folio actualizado correctamente.');
                    cargarFolios();
                }).catch(function (error) {
                    mostrarAlerta(alertaDetalle, 'error', error.message);
                }).finally(function () {
                    var cerradoAhora = selectEstado.value === 'Cerrado' && selectEstado.disabled;
                    btnGuardarEstado.disabled = cerradoAhora;
                    btnGuardarEstado.textContent = 'Actualizar Folio y Guardar Log';
                });
            });
        }

        cargarFolios();
    }

    /* Renderiza barras horizontales CSS proporcionales sin librerías externas. */
    function renderBarrasCSS(contenedor, items, totalBase) {
        limpiarNodo(contenedor);

        if (!items.length) {
            contenedor.appendChild(crearElemento('p', 'oirs-subtitle', 'Sin datos disponibles.'));
            return;
        }

        var divisor = totalBase > 0 ? totalBase : 1;

        items.forEach(function (item) {
            var porcentaje = Math.round((item.valor / divisor) * 100);
            var fila = crearElemento('div', 'oirs-bar-row');

            var header = crearElemento('div', 'oirs-bar-header');
            header.appendChild(crearElemento('span', '', item.etiqueta));
            header.appendChild(crearElemento('span', '', item.valor + ' (' + porcentaje + '%)'));
            fila.appendChild(header);

            var track = crearElemento('div', 'oirs-bar-track');
            var fill = crearElemento('div', item.esAlerta ? 'oirs-bar-fill oirs-bar-fill-danger' : 'oirs-bar-fill');
            fill.style.width = Math.min(100, Math.max(0, porcentaje)) + '%';
            track.appendChild(fill);
            fila.appendChild(track);

            if (item.subtexto) {
                fila.appendChild(crearElemento('span', 'oirs-bar-sub', item.subtexto));
            }

            contenedor.appendChild(fila);
        });
    }

    /* Inicializa la vista del Dashboard Departamental ([oirs_dashboard_depto]). */
    function inicializarDashboardDepto() {
        var kpiTotal = document.getElementById('oirs-kpi-total');
        if (!kpiTotal) {
            return;
        }

        var kpiPendientes = document.getElementById('oirs-kpi-pendientes');
        var kpiAlerta = document.getElementById('oirs-kpi-alerta');
        var kpiVencidasFoot = document.getElementById('oirs-kpi-vencidas-foot');
        var kpiSatisfaccion = document.getElementById('oirs-kpi-satisfaccion');
        var kpiEncuestasFoot = document.getElementById('oirs-kpi-encuestas-foot');
        var kpiEspera = document.getElementById('oirs-kpi-espera');
        var chartCesfam = document.getElementById('oirs-chart-cesfam');
        var chartEstado = document.getElementById('oirs-chart-estado');
        var chartTipo = document.getElementById('oirs-chart-tipo');
        var alertaDash = document.getElementById('oirs-dash-alert');
        var btnRefrescar = document.getElementById('oirs-dash-refrescar');

        function cargarMetricas() {
            ocultarAlerta(alertaDash);

            apiFetch('metricas', {
                method: 'GET',
                useWpNonce: true
            }).then(function (data) {
                var totales = data.totales || {};
                var encuestas = data.encuestas || {};

                var totalFolios = parseInt(totales.total_folios || 0, 10);
                var cumplidos = parseInt(totales.cumplidos || 0, 10);
                var pendientes = Math.max(0, totalFolios - cumplidos);
                var enAlerta = parseInt(totales.en_alerta_critica || 0, 10);
                var vencidos = parseInt(totales.vencidos || 0, 10);

                kpiTotal.textContent = String(totalFolios);
                kpiPendientes.textContent = String(pendientes);
                kpiAlerta.textContent = String(enAlerta);
                kpiVencidasFoot.textContent = vencidos + ' vencidas (> 15 días hábiles)';

                var promedio = Number(encuestas.promedio_calificacion || 0).toFixed(2);
                var totalEnc = parseInt(encuestas.total_encuestas || 0, 10);
                var pctEspera = Number(encuestas.porcentaje_espera_adecuada || 0).toFixed(1);

                kpiSatisfaccion.textContent = promedio + ' / 5';
                kpiEncuestasFoot.textContent = totalEnc + ' encuestas anónimas';
                kpiEspera.textContent = pctEspera + '%';

                var itemsCesfam = (Array.isArray(data.por_cesfam) ? data.por_cesfam : []).map(function (c) {
                    var alertasC = parseInt(c.en_alerta_critica || 0, 10);
                    return {
                        etiqueta: textoSeguro(c.nombre),
                        valor: parseInt(c.total_folios || 0, 10),
                        esAlerta: alertasC > 0,
                        subtexto: alertasC > 0 ? (alertasC + ' en alerta SLA crítica') : ''
                    };
                });
                renderBarrasCSS(chartCesfam, itemsCesfam, totalFolios);

                var porEstado = data.por_estado || {};
                var itemsEstado = Object.keys(porEstado).map(function (clave) {
                    return {
                        etiqueta: textoSeguro(clave),
                        valor: parseInt(porEstado[clave] || 0, 10),
                        esAlerta: false
                    };
                });
                renderBarrasCSS(chartEstado, itemsEstado, totalFolios);

                var porTipo = data.por_tipo || {};
                var itemsTipo = Object.keys(porTipo).map(function (clave) {
                    var etiquetaTipo = (clave === 'Felicitacion') ? 'Felicitación' : textoSeguro(clave);
                    return {
                        etiqueta: etiquetaTipo,
                        valor: parseInt(porTipo[clave] || 0, 10),
                        esAlerta: clave === 'Reclamo'
                    };
                });
                renderBarrasCSS(chartTipo, itemsTipo, totalFolios);
            }).catch(function (error) {
                mostrarAlerta(alertaDash, 'error', error.message);
            });
        }

        if (btnRefrescar) {
            btnRefrescar.addEventListener('click', cargarMetricas);
        }

        cargarMetricas();
    }

    document.addEventListener('DOMContentLoaded', function () {
        cargarCesfamsSiFaltan();
        inicializarFormularioRSC();
        inicializarEncuestaAnonima();
        inicializarBandejaAdmin();
        inicializarDashboardDepto();
    });
})();
