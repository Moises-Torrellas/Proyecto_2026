<?php

namespace App\modelo;

use Exception;
use PDO;

class ModeloAsignaciones extends Conexion
{
    private $id_asignacion;
    private $codigo_atleta;
    private $codigo_articulo;
    private $articulos;
    private $fecha_asignacion;
    private $estatus;

    private $filtro;
    private $fecha_inicio;
    private $fecha_fin;
    private $mostrar_inactivos;
    private $accion_actual;

    private $objArticulos;

    use VerificarExistencia;

    public function __construct()
    {
        parent::__construct();

        $this->campoWhitelist = [
            'id_asignacion'    => 'id_asignacion',
            'codigo_atleta'    => 'codigo_atleta',
            'codigo_articulo'  => 'codigo_articulo',
            'fecha_asignacion' => 'fecha_asignacion',
            'estatus'          => 'estatus',
            'filtro'           => 'filtro',
            'fecha_f'          => 'fecha_f',
            'anulados'         => 'anulados'
        ];

        $this->llavePrimaria = 'id_asignacion';
    }

    public function setArticulos(ModeloArticulosInventario $articulos)
    {
        $this->objArticulos = $articulos;
    }

    public function ProcesarDatos(array $datos): array
    {
        if (empty($datos)) {
            return ['accion' => 'error', 'codigo' => 'ERR_VACIO'];
        }

        $this->ValidarExpresiones($datos);

        $accion = $datos['accion'] ?? null;
        $this->accion_actual = $accion;

        $this->id_asignacion    = $datos['id_asignacion'] ?? null;
        $this->codigo_atleta    = $datos['codigo_atleta'] ?? null;
        $this->codigo_articulo  = $datos['codigo_articulo'] ?? null;
        $this->articulos        = $datos['articulos'] ?? null;
        $this->fecha_asignacion = $datos['fecha_asignacion'] ?? null;
        $this->estatus          = $datos['estatus'] ?? null;

        $this->filtro            = $datos['filtro'] ?? '';
        $this->fecha_inicio      = $datos['fecha_asignacion'] ?? '';
        $this->fecha_fin         = $datos['fecha_f'] ?? '';
        $this->mostrar_inactivos = $datos['anulados'] ?? 0;

        return match ($accion) {
            'consultar' => $this->ConsultarAsignaciones(),
            'generar'   => $this->ConsultarAsignaciones(),
            'buscar'    => $this->Buscar(), // <-- NUEVO METODO AÑADIDO
            'incluir'   => $this->IncluirAsignacion(),
            'modificar' => $this->ModificarAsignacion(),
            'anular'    => $this->AnularAsignacion(),
            default     => ['accion' => 'error', 'codigo' => 'ERR_ACCION']
        };
    }

    // NUEVO METODO PARA LA BITÁCORA: Trae los datos antes de tocarlos
    public function Buscar($id = null): array
    {
        $conex = null;
        try {
            $codigo = ($id === null) ? $this->id_asignacion : $id;
            $conex = $this->conex();
            $sentencia = "SELECT * FROM asignaciones WHERE id_asignacion = :id";
            $stmt = $conex->prepare($sentencia);
            $stmt->bindParam(':id', $codigo);
            $stmt->execute();
            $datos = $stmt->fetchAll(PDO::FETCH_ASSOC);
            return array('accion' => 'buscar', 'datos' => $datos);
        } catch (Exception $e) {
            logs('Asignaciones', $e->getMessage(), 'Modelo_Buscar');
            return array('accion' => 'error', 'mensaje' => $e->getMessage());
        } finally {
            $conex = null;
        }
    }

    public function ConsultarAsignacionesDevolucion(): array
    {
        $conex = null;
        try {
            $conex = $this->conex();
            $sql = "SELECT a.id_asignacion, a.estatus as estatus_asignacion,
                           CONCAT(at.p_nombre, ' ', at.p_apellidos) as atleta,
                           c.nombre as articulo
                    FROM asignaciones a
                    INNER JOIN atletas at ON a.codigo_atleta = at.codigo_atleta
                    INNER JOIN articulos_inventario e ON a.codigo_articulo = e.codigo_articulo
                    INNER JOIN catalogo c ON e.id_catalogo = c.id_catalogo
                    ORDER BY a.fecha_asignacion DESC";
            $stmt = $conex->prepare($sql);
            $stmt->execute();
            $datos = $stmt->fetchAll(PDO::FETCH_ASSOC);

            return ['accion' => 'consultar', 'datos' => $datos];
        } catch (Exception $e) {
            logs('Asignaciones', $e->getMessage(), 'Modelo_ConsultarAsignacionesDevolucion');
            return ['accion' => 'error', 'codigo' => 'ERR_BD', 'mensaje' => $e->getMessage()];
        } finally {
            $conex = null;
        }
    }

    public function ConsultarAsignaciones(): array
    {
        $conex = null;
        try {
            $conex = $this->conex();

            // 1. Llamamos directamente a la vista. El código queda súper limpio.
            $sql = "SELECT * FROM vista_asignaciones_general WHERE 1=1";

            // 2. Aplicamos los filtros usando los nombres de las columnas de la vista
            if (!empty($this->filtro)) {
                $sql .= " AND (atleta LIKE :filtro1 OR doc_identidad LIKE :filtro2 OR articulo LIKE :filtro3 OR fecha_vista LIKE :filtro4 OR fecha_real LIKE :filtro5)";
            }

            if (!empty($this->codigo_atleta)) {
                $sql .= " AND codigo_atleta = :codigo_atleta";
            }
            if (!empty($this->codigo_articulo)) {
                $sql .= " AND codigo_articulo = :codigo_articulo";
            }
            if (!empty($this->fecha_inicio) && !empty($this->fecha_fin)) {
                $sql .= " AND DATE(fecha_real) BETWEEN :fecha_inicio AND :fecha_fin";
            } else if (!empty($this->fecha_inicio)) {
                $sql .= " AND DATE(fecha_real) >= :fecha_inicio";
            } else if (!empty($this->fecha_fin)) {
                $sql .= " AND DATE(fecha_real) <= :fecha_fin";
            }

            if ($this->accion_actual === 'generar' && empty($this->mostrar_inactivos)) {
                $sql .= " AND estatus_asignacion = 1";
            }

            $sql .= " ORDER BY atleta ASC, fecha_real DESC";

            $stmt = $conex->prepare($sql);

            if (!empty($this->filtro)) {
                $p = '%' . $this->filtro . '%';
                $stmt->bindValue(':filtro1', $p);
                $stmt->bindValue(':filtro2', $p);
                $stmt->bindValue(':filtro3', $p);
                $stmt->bindValue(':filtro4', $p);
                $stmt->bindValue(':filtro5', $p);
            }
            if (!empty($this->codigo_atleta)) $stmt->bindValue(':codigo_atleta', $this->codigo_atleta);
            if (!empty($this->codigo_articulo)) $stmt->bindValue(':codigo_articulo', $this->codigo_articulo);
            if (!empty($this->fecha_inicio)) $stmt->bindValue(':fecha_inicio', $this->fecha_inicio);
            if (!empty($this->fecha_fin)) $stmt->bindValue(':fecha_fin', $this->fecha_fin);

            $stmt->execute();
            $datos = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $agrupado = [];
            foreach ($datos as $fila) {
                $id = $fila['codigo_atleta'];
                if (!isset($agrupado[$id])) {
                    $agrupado[$id] = [
                        'codigo_atleta' => $id,
                        'nombre_completo' => $fila['atleta'],
                        'doc_identidad' => $fila['doc_identidad'] ?? 'Sin CI',
                        'asignaciones' => []
                    ];
                }
                $agrupado[$id]['asignaciones'][] = [
                    'id_asignacion' => $fila['id_asignacion'],
                    'codigo_articulo' => $fila['codigo_articulo'],
                    'articulo' => $fila['articulo'],
                    'codigo_club' => $fila['codigo_club'],
                    'fecha_vista' => $fila['fecha_vista'],
                    'fecha_real' => $fila['fecha_real'],
                    'estatus' => $fila['estatus_asignacion']
                ];
            }

            return ['accion' => 'consultar', 'datos' => array_values($agrupado)];
        } catch (Exception $e) {
            logs('Asignaciones', $e->getMessage(), 'Modelo_Consultar');
            return ['accion' => 'error', 'codigo' => 'ERR_BD', 'mensaje' => $e->getMessage()];
        } finally {
            $conex = null;
        }
    }

    /**
     * Registra la asignación de uno o varios artículos a un mismo atleta en una sola transacción.
     * Si cualquiera de los artículos no es válido, no se registra ninguno.
     */
    private function IncluirAsignacion(): array
    {
        $conex = null;

        // Lista de artículos a asignar (lote) o, por compatibilidad, un único artículo
        $lista = !empty($this->articulos)
            ? array_values(array_unique(array_map('strval', $this->articulos)))
            : [(string)$this->codigo_articulo];

        $datos_nuevos = [
            'codigo_atleta' => $this->codigo_atleta,
            'fecha_asignacion' => $this->fecha_asignacion,
            'estatus' => 1
        ];
        if (count($lista) === 1) {
            $datos_nuevos['codigo_articulo'] = $lista[0];
        } else {
            $datos_nuevos['articulos'] = $lista;
        }

        try {
            $conex = $this->conex();
            $conex->beginTransaction();

            // Cancela toda la transacción e informa el artículo que causó el error
            $fallar = function (string $codigo, $articulo_error = null) use (&$conex, $datos_nuevos) {
                if ($conex && $conex->inTransaction()) $conex->rollBack();
                $respuesta = ['accion' => 'error', 'codigo' => $codigo, 'datos_nuevos' => json_encode($datos_nuevos)];
                if ($articulo_error !== null) $respuesta['articulo_error'] = $articulo_error;
                return $respuesta;
            };

            if (!$this->verificarExistencia('codigo_atleta', $this->codigo_atleta, 'atletas', null)) {
                return $fallar('ERR_ATLETA_NO_EXISTE');
            }

            $stmtCheck = $conex->prepare("
                SELECT ai.estatus, ai.codigo_club, c.codigo_posicion
                FROM articulos_inventario ai
                INNER JOIN catalogo c ON ai.id_catalogo = c.id_catalogo
                WHERE ai.codigo_articulo = ? FOR UPDATE
            ");
            $stmtInsert = $conex->prepare("INSERT INTO asignaciones (codigo_atleta, codigo_articulo, fecha_asignacion, estatus) VALUES (?, ?, ?, 1)");

            $posicion_atleta = null;
            $posicion_consultada = false;

            foreach ($lista as $codigo_articulo) {
                $stmtCheck->execute([$codigo_articulo]);
                $articulo = $stmtCheck->fetch(PDO::FETCH_ASSOC);

                if (!$articulo) return $fallar('ERR_EQUIPO_NO_EXISTE', $codigo_articulo);
                if ($articulo['estatus'] != 1) return $fallar('ERR_EQUIPO_OCUPADO', $articulo['codigo_club'] ?? $codigo_articulo);

                if (!empty($articulo['codigo_posicion'])) {
                    // La posición del atleta se consulta una sola vez
                    if (!$posicion_consultada) {
                        $stmtAtleta = $conex->prepare("SELECT codigo_posicion FROM inscripciones WHERE codigo_atleta = ? AND estatus = 1 LIMIT 1");
                        $stmtAtleta->execute([$this->codigo_atleta]);
                        $posicion_atleta = $stmtAtleta->fetchColumn();
                        $posicion_consultada = true;
                    }

                    if ($posicion_atleta != $articulo['codigo_posicion']) {
                        return $fallar('ERR_POSICION_NO_COINCIDE', $articulo['codigo_club'] ?? $codigo_articulo);
                    }
                }

                $stmtInsert->execute([$this->codigo_atleta, $codigo_articulo, $this->fecha_asignacion]);
                $this->objArticulos->CambiarEstatus($codigo_articulo, 2, $conex);
            }

            $conex->commit();
            // NUEVO: Devolvemos los datos nuevos para la bitácora
            return [
                'accion' => 'exito',
                'mensaje' => 'Asignación procesada.',
                'total' => count($lista),
                'datos_nuevos' => json_encode($datos_nuevos)
            ];
        } catch (Exception $e) {
            if ($conex && $conex->inTransaction()) $conex->rollBack();
            logs('Asignaciones', $e->getMessage(), 'Modelo_Incluir');
            return ['accion' => 'error', 'codigo' => 'ERR_BD', 'datos_nuevos' => json_encode($datos_nuevos)];
        } finally {
            $conex = null;
        }
    }

    private function ModificarAsignacion(): array
    {
        $conex = null;
        $datos_nuevos = [
            'id_asignacion' => $this->id_asignacion,
            'codigo_atleta' => $this->codigo_atleta,
            'codigo_articulo' => $this->codigo_articulo,
            'fecha_asignacion' => $this->fecha_asignacion
        ];

        try {
            $conex = $this->conex();
            $conex->beginTransaction();

            if (!$this->verificarExistencia('id_asignacion', $this->id_asignacion, 'asignaciones', null)) {
                return ['accion' => 'error', 'codigo' => 'ERR_NO_EXISTE', 'datos_nuevos' => json_encode($datos_nuevos)];
            }

            $stmtOld = $conex->prepare("SELECT codigo_articulo, estatus FROM asignaciones WHERE id_asignacion = ? FOR UPDATE");
            $stmtOld->execute([$this->id_asignacion]);
            $datosViejos = $stmtOld->fetch(PDO::FETCH_ASSOC);

            // Evitar editar equipos ya devueltos o anulados
            if ($datosViejos['estatus'] != 1) {
                return ['accion' => 'error', 'codigo' => 'ERR_ESTATUS', 'datos_nuevos' => json_encode($datos_nuevos)];
            }

            $viejoEquipo = $datosViejos['codigo_articulo'];

            if ($viejoEquipo != $this->codigo_articulo) {
                $stmtCheck = $conex->prepare("
                    SELECT ai.estatus, c.codigo_posicion
                    FROM articulos_inventario ai
                    INNER JOIN catalogo c ON ai.id_catalogo = c.id_catalogo
                    WHERE ai.codigo_articulo = ? FOR UPDATE
                ");
                $stmtCheck->execute([$this->codigo_articulo]);
                $articulo = $stmtCheck->fetch(PDO::FETCH_ASSOC);

                if (!$articulo) return ['accion' => 'error', 'codigo' => 'ERR_EQUIPO_NO_EXISTE', 'datos_nuevos' => json_encode($datos_nuevos)];
                if ($articulo['estatus'] != 1) return ['accion' => 'error', 'codigo' => 'ERR_EQUIPO_NO_DISPONIBLE', 'datos_nuevos' => json_encode($datos_nuevos)];

                if (!empty($articulo['codigo_posicion'])) {
                    $stmtAtleta = $conex->prepare("SELECT codigo_posicion FROM atletas WHERE codigo_atleta = ? LIMIT 1");
                    $stmtAtleta->execute([$this->codigo_atleta]);
                    $posicion_atleta = $stmtAtleta->fetchColumn();

                    if ($posicion_atleta != $articulo['codigo_posicion']) {
                        return ['accion' => 'error', 'codigo' => 'ERR_POSICION_NO_COINCIDE', 'datos_nuevos' => json_encode($datos_nuevos)];
                    }
                }

                $this->objArticulos->CambiarEstatus($viejoEquipo, 1, $conex); // Libera el viejo
                $this->objArticulos->CambiarEstatus($this->codigo_articulo, 2, $conex); // Ocupa el nuevo
            } else {
                // Verificar si se cambia de atleta manteniendo el equipo, debemos validar la posición igual
                $stmtCheck = $conex->prepare("
                    SELECT c.codigo_posicion
                    FROM articulos_inventario ai
                    INNER JOIN catalogo c ON ai.id_catalogo = c.id_catalogo
                    WHERE ai.codigo_articulo = ?
                ");
                $stmtCheck->execute([$this->codigo_articulo]);
                $codigo_posicion = $stmtCheck->fetchColumn();

                if (!empty($codigo_posicion)) {
                    $stmtAtleta = $conex->prepare("SELECT codigo_posicion FROM atletas WHERE codigo_atleta = ? LIMIT 1");
                    $stmtAtleta->execute([$this->codigo_atleta]);
                    $posicion_atleta = $stmtAtleta->fetchColumn();

                    if ($posicion_atleta != $codigo_posicion) {
                        return ['accion' => 'error', 'codigo' => 'ERR_POSICION_NO_COINCIDE', 'datos_nuevos' => json_encode($datos_nuevos)];
                    }
                }
            }

            $sqlUpdate = "UPDATE asignaciones SET codigo_atleta = ?, codigo_articulo = ?, fecha_asignacion = ? WHERE id_asignacion = ?";
            $conex->prepare($sqlUpdate)->execute([$this->codigo_atleta, $this->codigo_articulo, $this->fecha_asignacion, $this->id_asignacion]);

            $conex->commit();
            // NUEVO: Devolvemos los datos nuevos
            return ['accion' => 'exito', 'mensaje' => 'Modificación exitosa.', 'datos_nuevos' => json_encode($datos_nuevos)];
        } catch (Exception $e) {
            if ($conex && $conex->inTransaction()) $conex->rollBack();
            logs('Asignaciones', $e->getMessage(), 'Modelo_Modificar');
            return ['accion' => 'error', 'codigo' => 'ERR_BD', 'datos_nuevos' => json_encode($datos_nuevos)];
        } finally {
            $conex = null;
        }
    }

    private function AnularAsignacion(): array
    {
        $conex = null;
        try {
            $conex = $this->conex();
            $conex->beginTransaction();

            if (!$this->verificarExistencia('id_asignacion', $this->id_asignacion, 'asignaciones', null)) {
                return ['accion' => 'error', 'codigo' => 'ERR_NO_EXISTE'];
            }

            $stmtCheck = $conex->prepare("SELECT codigo_articulo FROM asignaciones WHERE id_asignacion = ? FOR UPDATE");
            $stmtCheck->execute([$this->id_asignacion]);
            $codigo_articulo_actual = $stmtCheck->fetchColumn();

            $stmtAnular = $conex->prepare("UPDATE asignaciones SET estatus = 3 WHERE id_asignacion = ?");
            $stmtAnular->execute([$this->id_asignacion]);

            if ($codigo_articulo_actual !== false) {
                $this->objArticulos->CambiarEstatus($codigo_articulo_actual, 1, $conex);
            }

            $conex->commit();
            return ['accion' => 'exito', 'mensaje' => 'Asignación anulada.'];
        } catch (Exception $e) {
            if ($conex && $conex->inTransaction()) $conex->rollBack();
            logs('Asignaciones', $e->getMessage(), 'Modelo_Anular');
            return ['accion' => 'error', 'codigo' => 'ERR_BD'];
        } finally {
            $conex = null;
        }
    }

    public function CambiarEstatusAsignacion($id_asignacion, $nuevo_estatus, $conex = null): bool
    {
        $c = $conex ?? $this->conex();
        try {
            $sql = "UPDATE asignaciones SET estatus = :estatus WHERE id_asignacion = :id";
            $stmt = $c->prepare($sql);
            $stmt->execute([
                ':estatus' => $nuevo_estatus,
                ':id'      => $id_asignacion
            ]);
            return true;
        } catch (Exception $e) {
            logs('Asignaciones', $e->getMessage(), 'Modelo_CambiarEstatusAsignacion');
            throw new Exception("Error al actualizar el estatus de la asignación.");
        }
    }

    private function ValidarExpresiones(array $datos): void
    {
        // Se mantiene la regex original de IDs
        $regexId = '/^[0-9]+$/';
        $regexFecha = '/^\d{4}-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/';

        if (!empty($datos['id_asignacion']) && !preg_match($regexId, $datos['id_asignacion'])) {
            throw new Exception('ID de asignación inválido.');
        }
        if (!empty($datos['codigo_atleta']) && !preg_match($regexId, $datos['codigo_atleta'])) {
            throw new Exception('Atleta inválido.');
        }
        if (!empty($datos['codigo_articulo']) && !preg_match($regexId, (string)$datos['codigo_articulo'])) {
            throw new Exception('Artículo inválido.');
        }
        if (isset($datos['articulos'])) {
            if (!is_array($datos['articulos']) || empty($datos['articulos'])) {
                throw new Exception('La lista de artículos es inválida.');
            }
            foreach ($datos['articulos'] as $articulo) {
                if (!preg_match($regexId, (string)$articulo)) {
                    throw new Exception('Uno de los artículos seleccionados es inválido.');
                }
            }
        }

        if (!empty($datos['fecha_asignacion']) && !preg_match($regexFecha, $datos['fecha_asignacion'])) {
            throw new Exception('Formato de fecha de asignación inválido. Use AAAA-MM-DD.');
        }
        if (!empty($datos['fecha_f']) && !preg_match($regexFecha, $datos['fecha_f'])) {
            throw new Exception('Formato de fecha de fin inválido. Use AAAA-MM-DD.');
        }

        // Validación global de fechas
        if (!empty($datos['fecha_asignacion']) && $datos['fecha_asignacion'] < '2024-01-01') {
            throw new Exception('Fecha inválida. El sistema no admite registros anteriores al 2024.');
        }

        if (!empty($datos['fecha_asignacion']) && isset($datos['accion']) && $datos['accion'] === 'incluir') {
            $hoy = date('Y-m-d');
            if ($datos['fecha_asignacion'] < $hoy) {
                throw new Exception('La fecha de la nueva asignación no puede ser menor al día actual.');
            }
        }
    }
}
