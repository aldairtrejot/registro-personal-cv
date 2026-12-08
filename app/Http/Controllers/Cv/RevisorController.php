<?php

namespace App\Http\Controllers\Cv;

use App\Http\Controllers\Controller;
use App\Http\Requests\Cv\ActualizarCvRevisorRequest;
use App\Mail\CvRechazadoMail;
use App\Models\Cv\Empleado;
use App\Models\Cv\CvExperienciaLaboral;
use App\Models\Cv\CvEstudiosAcademicos;
use App\Models\Cv\CvCursosCapacitaciones;
use App\Models\Cv\CvTokenAcceso;
use App\Services\Cv\CvFolioService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class RevisorController extends Controller
{
    public function index(Request $request)
    {
        $query = Empleado::query()
            ->with(['puesto']);

        if ($request->filled('status')) {
            $map = [
                'sin_estatus' => 0,
                'edicion'   => 1,
                'enviado'   => 2,
                'aprobado'  => 3,
                'rechazado' => 4,
            ];

            if (isset($map[$request->status])) {
                $query->where('estatus_cv', $map[$request->status]);
            }
        }

        if ($request->filled('q')) {
            $q = strtolower($request->q);
            $query->where(function ($qBuilder) use ($q) {
                $qBuilder->whereRaw('LOWER(curp) LIKE ?', ["%{$q}%"])
                    ->orWhereRaw('LOWER(nombre) LIKE ?', ["%{$q}%"])
                    ->orWhereRaw('LOWER(primer_apellido) LIKE ?', ["%{$q}%"])
                    ->orWhereRaw('LOWER(segundo_apellido) LIKE ?', ["%{$q}%"])
                    ->orWhereRaw('LOWER(area_adscripcion) LIKE ?', ["%{$q}%"]);
            });
        }

        $empleados = $query
            ->orderBy('nombre')
            ->get()
            ->map(function (Empleado $e) {
                return [
                    'id' => $e->id_tbl_empleados,
                    'nombre' => trim("{$e->nombre} {$e->primer_apellido} {$e->segundo_apellido}"),
                    'curp' => $e->curp,
                    'area' => $e->area_adscripcion,
                    'puesto' => $e->puesto_label,
                    'estatus_cv' => $e->estatus_cv,
                    'fechaActualizacion' => $e->actualizado_en
                        ? \Carbon\Carbon::parse($e->actualizado_en)->format('d/m/Y H:i')
                        : null,
                    'status' => $this->cvStatusLabel($e->estatus_cv),
                ];
            });

        return response()->json($empleados);
    }

    public function show($id)
    {
        $empleado = Empleado::with(['puesto'])->findOrFail($id);

        if (empty($empleado->puesto_actual)) {
            $empleado->setAttribute('puesto_actual', $empleado->puesto_label);
        }

        $empleado->setAttribute(
            'fecha_inicio_puesto',
            $empleado->fecha_inicio_puesto
                ? \Carbon\Carbon::parse($empleado->fecha_inicio_puesto)->format('Y-m-d')
                : null
        );

        $experiencias = CvExperienciaLaboral::where('id_tbl_empleados', $id)
            ->orderBy('orden')
            ->get();

        $estudios = CvEstudiosAcademicos::where('id_tbl_empleados', $id)->first();

        $cursos = CvCursosCapacitaciones::where('id_tbl_empleados', $id)
            ->orderBy('orden')
            ->get();

        return response()->json([
            'empleado' => $empleado,
            'experiencias' => $experiencias,
            'estudios' => $estudios,
            'cursos' => $cursos,
        ]);
    }

    public function update(ActualizarCvRevisorRequest $request, int $id)
    {
        $data = $request->validated();
        DB::transaction(function () use ($id, $data) {
            $empleado = Empleado::whereKey($id)->lockForUpdate()->firstOrFail();
            $curpAnterior = $empleado->curp;
            foreach ($data['datos_personales'] ?? [] as $campo => $valor) {
                $columna = ['nombres' => 'nombre', 'fecha_inicio' => 'fecha_inicio_puesto'][$campo] ?? $campo;
                $empleado->{$columna} = is_string($valor)
                    ? ($campo === 'correo' ? Str::lower(trim($valor)) : Str::upper(trim($valor))) : $valor;
            }
            if ($empleado->curp !== $curpAnterior) {
                CvTokenAcceso::where('curp', $curpAnterior)->update(['curp' => $empleado->curp]);
            }
            if (array_key_exists('experiencias', $data)) {
                CvExperienciaLaboral::where('id_tbl_empleados', $id)->delete();
                foreach (array_values($data['experiencias']) as $i => $experiencia) {
                    $payload = ['id_tbl_empleados' => $id, 'orden' => $i + 1];
                    foreach ($experiencia as $campo => $valor) {
                        $payload[$campo === 'campo' ? 'campo_experiencia' : $campo] = $this->textoCv($valor);
                    }
                    CvExperienciaLaboral::create($payload);
                }
            }
            if (array_key_exists('estudios', $data)) {
                if ($data['estudios'] === null) {
                    CvEstudiosAcademicos::where('id_tbl_empleados', $id)->delete();
                } else {
                    $estudios = CvEstudiosAcademicos::firstOrNew(['id_tbl_empleados' => $id]);
                    $estudios->fill(array_map(fn ($valor) => $this->textoCv($valor), $data['estudios']));
                    $estudios->save();
                }
            }
            if (array_key_exists('cursos', $data)) {
                CvCursosCapacitaciones::where('id_tbl_empleados', $id)->delete();
                foreach (array_values($data['cursos']) as $i => $curso) {
                    CvCursosCapacitaciones::create([
                        'id_tbl_empleados' => $id, 'orden' => $i + 1,
                        'periodo' => $this->textoCv($curso['periodo']),
                        'nombre_curso' => $this->textoCv($curso['nombre']),
                        'institucion' => $this->textoCv($curso['institucion']),
                    ]);
                }
            }
            // La corrección no aprueba, rechaza ni reasigna el folio.
            $empleado->touch();
        });
        Log::info('CV corregido por revisor', [
            'empleado_id' => $id, 'revisor_id' => $request->user()->getAuthIdentifier(),
            'secciones' => array_keys($data),
        ]);

        return $this->show($id);
    }

    private function textoCv($valor)
    {
        return is_string($valor) ? Str::upper(trim($valor)) : $valor;
    }

    public function catalogoPuestos()
    {
        $puestos = DB::table('profesionalizacion.cat_puestos')
            ->select('id_puesto', 'nombre')
            ->orderBy('id_puesto', 'asc')
            ->get();

        return response()->json($puestos);
    }

    public function updatePuesto(Request $request, $id)
    {
        $data = $request->validate([
            'id_puesto' => 'required|integer|min:1',
        ], [
            'id_puesto.required' => 'Selecciona un puesto.',
            'id_puesto.integer' => 'El puesto seleccionado no es válido.',
        ]);

        $empleado = Empleado::with(['puesto'])->findOrFail($id);

        $puesto = DB::table('profesionalizacion.cat_puestos')
            ->select('id_puesto', 'nombre')
            ->where('id_puesto', (int) $data['id_puesto'])
            ->first();

        if (!$puesto) {
            return response()->json([
                'message' => 'El puesto seleccionado no existe en el catálogo.',
            ], 422);
        }

        $empleado->id_puesto = (int) $puesto->id_puesto;
        $empleado->id_puesto_especifico = null;
        $empleado->puesto_actual = $puesto->nombre;
        $empleado->save();

        return response()->json([
            'ok' => true,
            'id_puesto' => (int) $empleado->id_puesto,
            'puesto_actual' => $puesto->nombre,
        ]);
    }

    public function updateStatus(Request $request, $id, CvFolioService $folioSvc)
    {
        $data = $request->validate([
            'status' => 'required|in:edicion,enviado,aprobado,rechazado',
            'motivo' => 'nullable|string|max:1000',
        ], [
            'status.required' => 'El estatus es obligatorio.',
            'status.in' => 'El estatus seleccionado no es válido.',
            'motivo.string' => 'El motivo debe ser texto.',
            'motivo.max' => 'El motivo no puede exceder 1000 caracteres.',
        ]);

        $status = $data['status'];
        $motivo = trim((string) ($data['motivo'] ?? ''));

        if ($status === 'rechazado' && $motivo === '') {
            return response()->json([
                'message' => 'El motivo de rechazo es obligatorio.',
            ], 422);
        }

        $map = [
            'edicion'   => 1,
            'enviado'   => 2,
            'aprobado'  => 3,
            'rechazado' => 4,
        ];

        $empleado = Empleado::findOrFail($id);

        DB::beginTransaction();

        try {
            $empleado->estatus_cv = $map[$status];

            if ($status === 'aprobado') {
                $consec = $folioSvc->asignarONormalizarAlAprobar((int) $empleado->id_tbl_empleados);
                $empleado->folio_cv = $consec;
                $empleado->motivo_rechazo_cv = null;
            } elseif ($status === 'rechazado') {
                $empleado->motivo_rechazo_cv = $motivo;
            } else {
                $empleado->motivo_rechazo_cv = null;
            }

            $empleado->save();

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            report($e);

            return response()->json([
                'message' => 'No se pudo actualizar el estatus del CV.',
            ], 500);
        }

        $correoEnviado = null;
        $message = 'Estatus actualizado correctamente.';

        if ($status === 'rechazado') {
            $correoEnviado = $this->enviarCorreoRechazo($empleado, $motivo);

            $message = $correoEnviado
                ? 'CV rechazado y notificación enviada.'
                : 'CV rechazado, pero no se pudo enviar el correo.';
        }

        if ($status === 'aprobado') {
            $message = 'CV aprobado correctamente.';
        }

        return response()->json([
            'ok' => true,
            'folio' => $empleado->folio_cv ?? null,
            'correo_enviado' => $correoEnviado,
            'message' => $message,
            'motivo_rechazo_cv' => $empleado->motivo_rechazo_cv,
        ]);
    }

    private function cvStatusLabel($estatus_cv)
    {
        return match ((int) $estatus_cv) {
            1 => 'edicion',
            2 => 'enviado',
            3 => 'aprobado',
            4 => 'rechazado',
            default => 'sin_estatus',
        };
    }

    private function enviarCorreoRechazo(Empleado $empleado, string $motivo): bool
    {
        $ultimoToken = CvTokenAcceso::where('curp', $empleado->curp)
            ->orderByDesc('creado_en')
            ->first();

        $correo = null;
        $origenCorreo = null;

        if ($ultimoToken && !empty($ultimoToken->correo)) {
            $correo = trim((string) $ultimoToken->correo);
            $origenCorreo = 'cv_token_acceso';
        } elseif (!empty($empleado->correo)) {
            $correo = trim((string) $empleado->correo);
            $origenCorreo = 'tbl_empleados';
        }

        Log::info('Resolución de correo para rechazo CV', [
            'empleado_id' => $empleado->id_tbl_empleados,
            'curp' => $this->maskCurp($empleado->curp),
            'correo_token' => $this->maskEmail($ultimoToken->correo ?? null),
            'correo_tbl_empleados' => $this->maskEmail($empleado->correo ?? null),
            'correo_final' => $this->maskEmail($correo),
            'origen_correo' => $origenCorreo,
        ]);

        if (!$correo) {
            Log::warning('No se encontró correo destino para rechazo CV', [
                'empleado_id' => $empleado->id_tbl_empleados,
                'curp' => $this->maskCurp($empleado->curp),
            ]);
            return false;
        }

        try {
            Mail::to($correo)->send(new CvRechazadoMail($empleado, $motivo));

            Log::info('Correo de rechazo enviado con Mailable', [
                'empleado_id' => $empleado->id_tbl_empleados,
                'curp' => $this->maskCurp($empleado->curp),
                'correo_final' => $this->maskEmail($correo),
                'origen_correo' => $origenCorreo,
            ]);

            return true;
        } catch (\Throwable $e) {
            report($e);

            Log::error('Error enviando correo de rechazo con Mailable', [
                'empleado_id' => $empleado->id_tbl_empleados,
                'curp' => $this->maskCurp($empleado->curp),
                'correo_final' => $this->maskEmail($correo),
                'origen_correo' => $origenCorreo,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    private function maskEmail(?string $email): ?string
    {
        $email = trim((string) ($email ?? ''));

        if ($email === '') {
            return null;
        }

        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        if ($domain === '') {
            return str_repeat('*', min(strlen($email), 8));
        }

        $visible = mb_substr($local, 0, 2);

        return $visible . '***@' . $domain;
    }

    private function maskCurp(?string $curp): ?string
    {
        $curp = strtoupper(trim((string) ($curp ?? '')));

        if ($curp === '') {
            return null;
        }

        if (strlen($curp) <= 8) {
            return str_repeat('*', strlen($curp));
        }

        return substr($curp, 0, 4) . str_repeat('*', max(0, strlen($curp) - 8)) . substr($curp, -4);
    }

    public function updateFolio(Request $request, $id, CvFolioService $folioSvc)
    {
        $data = $request->validate([
            'folio' => 'required|integer|min:1',
        ], [
            'folio.required' => 'Captura un folio.',
            'folio.integer'  => 'El folio debe ser numérico.',
            'folio.min'      => 'El folio debe ser mayor a 0.',
        ]);

        $empleado = Empleado::findOrFail($id);

        $folio = $folioSvc->asignarFolioManual((int) $empleado->id_tbl_empleados, (int) $data['folio'], 'manual');

        $empleado->folio_cv = $folio;
        $empleado->save();

        return response()->json([
            'ok' => true,
            'folio' => $folio,
        ]);
    }
}
