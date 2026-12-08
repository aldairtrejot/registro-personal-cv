<?php

namespace App\Http\Requests\Cv;

use App\Models\Cv\CatArea;
use App\Models\Cv\CatCarreraEspecifica;
use App\Models\Cv\CatCarreraGenerica;
use App\Models\Cv\CatCoordinacion;
use App\Models\Cv\CatNivelEstudios;
use App\Models\Cv\CatPais;
use App\Models\Cv\CatPuesto;
use App\Models\Cv\CatPuestoEspecifico;
use App\Models\Cv\CatUnidad;
use App\Models\Cv\Empleado;
use App\Rules\FechaInicioQuincena;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ActualizarCvRevisorRequest extends FormRequest
{
    public function authorize(): bool
    {
        // La ruta aplica auth y role:1,3 antes de resolver esta petición.
        return true;
    }

    protected function prepareForValidation(): void
    {
        $personales = $this->input('datos_personales');
        if (!is_array($personales)) return;
        foreach (['curp', 'correo'] as $campo) {
            if (isset($personales[$campo]) && is_string($personales[$campo])) {
                $personales[$campo] = $campo === 'curp'
                    ? strtoupper(trim($personales[$campo])) : strtolower(trim($personales[$campo]));
            }
        }
        $this->merge(['datos_personales' => $personales]);
    }

    public function rules(): array
    {
        return [
            'estatus_cv' => 'prohibited',
            'folio_cv' => 'prohibited',
            'motivo_rechazo_cv' => 'prohibited',
            'datos_personales' => 'sometimes|array:curp,correo,nombres,primer_apellido,segundo_apellido,nacionalidad,puesto_actual,fecha_inicio,area_adscripcion,id_puesto,id_puesto_especifico,id_unidad_adscripcion,id_coordinacion',
            'datos_personales.curp' => ['sometimes', 'required', 'string', 'regex:/^[A-Z]{4}\d{6}[HM][A-Z]{5}[0-9A-Z]{2}$/',
                Rule::unique(Empleado::class, 'curp')->ignore($this->route('id'), 'id_tbl_empleados')],
            'datos_personales.correo' => 'sometimes|nullable|email|max:150',
            'datos_personales.nombres' => 'sometimes|required|string|max:150',
            'datos_personales.primer_apellido' => 'sometimes|required|string|max:150',
            'datos_personales.segundo_apellido' => 'sometimes|nullable|string|max:150',
            'datos_personales.nacionalidad' => 'sometimes|nullable|in:NACIONAL,EXTRANJERO',
            'datos_personales.puesto_actual' => 'sometimes|nullable|string|max:150',
            'datos_personales.fecha_inicio' => ['bail', 'sometimes', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today', new FechaInicioQuincena()],
            'datos_personales.area_adscripcion' => 'sometimes|nullable|string|max:150',
            'datos_personales.id_puesto' => ['nullable', 'integer', Rule::exists(CatPuesto::class, 'id_puesto')],
            'datos_personales.id_puesto_especifico' => ['nullable', 'integer', Rule::exists(CatPuestoEspecifico::class, 'id_puesto_especifico')],
            'datos_personales.id_unidad_adscripcion' => ['nullable', 'integer', Rule::exists(CatUnidad::class, 'id_unidad')],
            'datos_personales.id_coordinacion' => ['nullable', 'integer', Rule::exists(CatCoordinacion::class, 'id_coordinacion')],
            'experiencias' => 'sometimes|array|max:3',
            'experiencias.*' => 'array:fecha_inicio,fecha_termino,sector,puesto,institucion,campo',
            'experiencias.*.fecha_inicio' => 'nullable|date_format:Y-m-d',
            'experiencias.*.fecha_termino' => 'nullable|date_format:Y-m-d|after_or_equal:experiencias.*.fecha_inicio',
            'experiencias.*.sector' => 'nullable|in:PÚBLICO,PRIVADO',
            'experiencias.*.puesto' => 'nullable|string|max:150',
            'experiencias.*.institucion' => 'nullable|string|max:200',
            'experiencias.*.campo' => 'nullable|string|max:100',
            'estudios' => 'sometimes|nullable|array:institucion,id_pais,pais,id_nivel_estudios,nivel,numero_cedula,id_carrera_especifica,carrera_especifica,id_carrera_generica,carrera_generica,id_area_estudios,area_estudios',
            'estudios.institucion' => 'nullable|string|max:200',
            'estudios.id_pais' => ['nullable', 'integer', Rule::exists(CatPais::class, 'id_pais')],
            'estudios.pais' => 'nullable|string|max:100',
            'estudios.id_nivel_estudios' => ['nullable', 'integer', Rule::exists(CatNivelEstudios::class, 'id_nivel_estudios')],
            'estudios.nivel' => 'nullable|string|max:100',
            'estudios.numero_cedula' => 'nullable|string|max:50',
            'estudios.id_carrera_especifica' => ['nullable', 'integer', Rule::exists(CatCarreraEspecifica::class, 'id_carrera_especifica')],
            'estudios.carrera_especifica' => 'nullable|string|max:150',
            'estudios.id_carrera_generica' => ['nullable', 'integer', Rule::exists(CatCarreraGenerica::class, 'id_carrera_generica')],
            'estudios.carrera_generica' => 'nullable|string|max:150',
            'estudios.id_area_estudios' => ['nullable', 'integer', Rule::exists(CatArea::class, 'id_area')],
            'estudios.area_estudios' => 'nullable|string|max:150',
            'cursos' => 'sometimes|array|max:5',
            'cursos.*' => 'array:periodo,nombre,institucion',
            'cursos.*.periodo' => 'required|string|max:100',
            'cursos.*.nombre' => 'required|string|max:200',
            'cursos.*.institucion' => 'required|string|max:200',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            foreach ((array) $this->input('experiencias', []) as $i => $experiencia) {
                if (is_array($experiencia) && !collect($experiencia)->contains(fn ($valor) => is_string($valor) && trim($valor) !== '')) {
                    $validator->errors()->add("experiencias.{$i}", 'Completa la experiencia o elimínala antes de guardar.');
                }
            }
        });
    }

    public function attributes(): array
    {
        return [
            'datos_personales.curp' => 'CURP', 'datos_personales.correo' => 'correo electrónico',
            'datos_personales.nombres' => 'nombre', 'datos_personales.primer_apellido' => 'primer apellido',
            'datos_personales.segundo_apellido' => 'segundo apellido', 'datos_personales.nacionalidad' => 'nacionalidad',
            'datos_personales.fecha_inicio' => 'fecha de inicio en el puesto',
            'datos_personales.area_adscripcion' => 'área de adscripción',
            'experiencias.*.fecha_inicio' => 'fecha inicial de la experiencia',
            'experiencias.*.fecha_termino' => 'fecha final de la experiencia',
            'cursos.*.periodo' => 'período del curso', 'cursos.*.nombre' => 'nombre del curso',
            'cursos.*.institucion' => 'institución del curso',
        ];
    }

    public function messages(): array
    {
        return [
            'datos_personales.curp.unique' => 'La CURP ya está registrada para otra persona.',
            'datos_personales.curp.regex' => 'La CURP debe tener un formato válido de 18 caracteres.',
            'datos_personales.fecha_inicio.before_or_equal' => 'La fecha de inicio en el puesto no puede ser posterior a hoy.',
        ];
    }
}
