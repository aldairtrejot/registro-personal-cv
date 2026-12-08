<?php

namespace Tests\Feature;

use App\Models\Cv\UsuarioSistema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RevisorCvEdicionTest extends TestCase
{
    private const CURP = 'PAAA900101HDFRRN01';

    protected function setUp(): void
    {
        parent::setUp();
        $this->app['url']->forceRootUrl('http://localhost');
        config(['database.default' => 'revisor_test', 'logging.default' => 'null',
            'database.connections.revisor_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::statement("ATTACH DATABASE ':memory:' AS profesionalizacion");
        DB::statement('CREATE TABLE profesionalizacion.tbl_empleados (id_tbl_empleados INTEGER PRIMARY KEY,
            curp TEXT UNIQUE, nombre TEXT, primer_apellido TEXT, segundo_apellido TEXT, correo TEXT,
            puesto_actual TEXT, fecha_inicio_puesto TEXT, area_adscripcion TEXT, id_puesto INTEGER,
            id_unidad_adscripcion INTEGER, nacionalidad TEXT, id_puesto_especifico INTEGER, id_coordinacion INTEGER,
            estatus_cv INTEGER, folio_cv TEXT, motivo_rechazo_cv TEXT, creado_en TEXT, actualizado_en TEXT)');
        DB::statement('CREATE TABLE profesionalizacion.tbl_cv_experiencia_laboral (id_tbl_cv_experiencia_laboral INTEGER PRIMARY KEY,
            id_tbl_empleados INTEGER, fecha_inicio TEXT, fecha_termino TEXT, sector TEXT, puesto TEXT,
            institucion TEXT, campo_experiencia TEXT, orden INTEGER)');
        DB::statement('CREATE TABLE profesionalizacion.tbl_cv_estudios_academicos (id_tbl_cv_estudios_academicos INTEGER PRIMARY KEY,
            id_tbl_empleados INTEGER, institucion TEXT, id_pais INTEGER, pais TEXT, id_nivel_estudios INTEGER,
            nivel TEXT, numero_cedula TEXT, carrera_generica TEXT, carrera_especifica TEXT, area_estudios TEXT,
            id_carrera_especifica INTEGER, id_carrera_generica INTEGER, id_area_estudios INTEGER)');
        DB::statement('CREATE TABLE profesionalizacion.tbl_cv_cursos_capacitaciones (id_tbl_cv_cursos_capacitaciones INTEGER PRIMARY KEY,
            id_tbl_empleados INTEGER, periodo TEXT, nombre_curso TEXT, institucion TEXT, orden INTEGER)');
        DB::statement('CREATE TABLE profesionalizacion.tbl_cv_tokens_acceso (id_tbl_cv_tokens_acceso INTEGER PRIMARY KEY, curp TEXT, correo TEXT)');
        DB::statement('CREATE TABLE profesionalizacion.rel_usuario_rol (id_usuario INTEGER, id_rol INTEGER, activo INTEGER)');
        foreach (['cat_puestos' => 'id_puesto', 'cat_puestos_especificos' => 'id_puesto_especifico',
            'cat_unidades' => 'id_unidad', 'cat_coordinaciones' => 'id_coordinacion', 'cat_paises' => 'id_pais',
            'cat_nivel_estudios' => 'id_nivel_estudios', 'cat_carreras_especificas' => 'id_carrera_especifica',
            'cat_carreras_genericas' => 'id_carrera_generica', 'cat_areas' => 'id_area'] as $table => $key) {
            DB::statement("CREATE TABLE profesionalizacion.{$table} ({$key} INTEGER PRIMARY KEY, nombre TEXT)");
            DB::table('profesionalizacion.'.$table)->insert([$key => 1, 'nombre' => 'CATALOGO']);
        }
        DB::table('profesionalizacion.tbl_empleados')->insert([
            'id_tbl_empleados' => 1, 'curp' => self::CURP, 'nombre' => 'ORIGINAL', 'primer_apellido' => 'APELLIDO',
            'correo' => 'original@example.test', 'estatus_cv' => 3, 'folio_cv' => '99', 'id_puesto' => 1,
            'fecha_inicio_puesto' => '2020-01-01', 'puesto_actual' => 'PUESTO ORIGINAL', 'nacionalidad' => 'NACIONAL',
        ]);
        DB::table('profesionalizacion.tbl_cv_experiencia_laboral')->insert(['id_tbl_empleados' => 1, 'puesto' => 'ORIGINAL', 'orden' => 1]);
        DB::table('profesionalizacion.tbl_cv_estudios_academicos')->insert(['id_tbl_empleados' => 1, 'institucion' => 'ORIGINAL']);
        DB::table('profesionalizacion.tbl_cv_cursos_capacitaciones')->insert([
            'id_tbl_empleados' => 1, 'nombre_curso' => 'ORIGINAL', 'periodo' => '2020', 'institucion' => 'ORIGINAL', 'orden' => 1,
        ]);
        DB::table('profesionalizacion.tbl_cv_tokens_acceso')->insert(['curp' => self::CURP, 'correo' => 'original@example.test']);
        DB::table('profesionalizacion.rel_usuario_rol')->insert(['id_usuario' => 9, 'id_rol' => 3, 'activo' => 1]);
        $user = new UsuarioSistema();
        $user->setRawAttributes(['id_usuario' => 9, 'username' => 'revisor', 'activo' => true]);
        $this->actingAs($user);
    }

    protected function tearDown(): void
    {
        DB::purge('revisor_test');
        parent::tearDown();
    }

    public function test_revisor_can_correct_every_section_and_curp_without_changing_status_or_folio(): void
    {
        $this->patchJson('/api/revisor/empleados/1', [
            'datos_personales' => ['curp' => 'paaa900101hdfrrn02', 'correo' => 'CORREGIDO@example.test',
                'nombres' => 'nombre corregido', 'primer_apellido' => 'nuevo', 'segundo_apellido' => 'segundo',
                'nacionalidad' => 'EXTRANJERO', 'fecha_inicio' => '2020-02-16', 'puesto_actual' => 'ESPECIFICO',
                'area_adscripcion' => 'AREA CORREGIDA', 'id_puesto' => 1, 'id_puesto_especifico' => 1,
                'id_unidad_adscripcion' => 1, 'id_coordinacion' => 1],
            'experiencias' => [['puesto' => 'PUESTO CORREGIDO', 'sector' => 'PÚBLICO', 'campo' => 'CAMPO',
                'fecha_inicio' => '2020-02-03', 'fecha_termino' => '2022-02-07', 'institucion' => 'INSTITUCION']],
            'estudios' => ['institucion' => 'UNIVERSIDAD', 'pais' => 'MEXICO', 'id_pais' => 1,
                'nivel' => 'LICENCIATURA', 'id_nivel_estudios' => 1, 'numero_cedula' => '00123',
                'id_carrera_especifica' => 1, 'id_carrera_generica' => 1, 'id_area_estudios' => 1,
                'carrera_especifica' => 'CARRERA', 'carrera_generica' => 'GENERICA', 'area_estudios' => 'AREA'],
            'cursos' => [['nombre' => 'CURSO CORREGIDO', 'periodo' => '01/01/2025 - 31/01/2025', 'institucion' => 'INSTITUCION']],
        ])->assertOk()->assertJsonPath('empleado.nombre', 'NOMBRE CORREGIDO')
            ->assertJsonPath('empleado.curp', 'PAAA900101HDFRRN02')->assertJsonPath('empleado.correo', 'corregido@example.test')
            ->assertJsonPath('empleado.estatus_cv', 3)->assertJsonPath('empleado.folio_cv', '99')
            ->assertJsonPath('empleado.puesto_label', 'ESPECIFICO')->assertJsonPath('experiencias.0.campo_experiencia', 'CAMPO')
            ->assertJsonPath('estudios.numero_cedula', '00123')->assertJsonPath('cursos.0.nombre_curso', 'CURSO CORREGIDO');
        $this->assertSame('PAAA900101HDFRRN02', DB::table('profesionalizacion.tbl_cv_tokens_acceso')->value('curp'));
    }

    public function test_partial_correction_preserves_every_omitted_field_and_section(): void
    {
        $before = $this->sections();
        $this->patchJson('/api/revisor/empleados/1', ['datos_personales' => ['nombres' => 'CORREGIDO']])
            ->assertOk()->assertJsonPath('empleado.nombre', 'CORREGIDO')->assertJsonPath('empleado.curp', self::CURP)
            ->assertJsonPath('empleado.estatus_cv', 3)->assertJsonPath('empleado.folio_cv', '99');
        $this->assertSame($before, $this->sections());
    }

    public function test_empty_lists_and_null_studies_remove_only_explicitly_selected_sections(): void
    {
        $this->patchJson('/api/revisor/empleados/1', ['experiencias' => [], 'estudios' => null, 'cursos' => []])
            ->assertOk()->assertJsonCount(0, 'experiencias')->assertJsonPath('estudios', null)->assertJsonCount(0, 'cursos')
            ->assertJsonPath('empleado.nombre', 'ORIGINAL')->assertJsonPath('empleado.folio_cv', '99');
    }

    public function test_invalid_date_or_duplicate_curp_does_not_change_saved_data(): void
    {
        DB::table('profesionalizacion.tbl_empleados')->insert(['id_tbl_empleados' => 2, 'curp' => 'PAAA900101HDFRRN02']);
        $before = json_encode(DB::table('profesionalizacion.tbl_empleados')->where('id_tbl_empleados', 1)->first());
        foreach (['fecha_inicio' => '2020-01-15', 'curp' => 'PAAA900101HDFRRN02'] as $field => $value) {
            $this->patchJson('/api/revisor/empleados/1', ['datos_personales' => ['nombres' => 'NO GUARDAR', $field => $value]])
                ->assertUnprocessable()->assertJsonValidationErrors('datos_personales.'.$field);
            $this->assertSame($before, json_encode(DB::table('profesionalizacion.tbl_empleados')->where('id_tbl_empleados', 1)->first()));
        }
    }

    public function test_invalid_catalog_references_and_blank_experiences_are_rejected(): void
    {
        $this->patchJson('/api/revisor/empleados/1', ['datos_personales' => ['id_puesto' => 999]])
            ->assertUnprocessable()->assertJsonValidationErrors('datos_personales.id_puesto');
        $this->patchJson('/api/revisor/empleados/1', ['experiencias' => [[]]])
            ->assertUnprocessable()->assertJsonValidationErrors('experiencias.0');
    }

    public function test_a_failure_in_later_section_rolls_back_the_whole_correction(): void
    {
        DB::statement("CREATE TRIGGER profesionalizacion.fail_course BEFORE INSERT ON tbl_cv_cursos_capacitaciones
            WHEN NEW.nombre_curso = 'FALLAR' BEGIN SELECT RAISE(ABORT, 'fallo sintetico'); END");
        $before = $this->sections();
        $this->withoutExceptionHandling();
        try {
            $this->patchJson('/api/revisor/empleados/1', [
                'datos_personales' => ['nombres' => 'NO GUARDAR', 'curp' => 'PAAA900101HDFRRN02'],
                'experiencias' => [['puesto' => 'NO GUARDAR']],
                'cursos' => [['nombre' => 'FALLAR', 'periodo' => '2025', 'institucion' => 'PRUEBA']],
            ]);
            $this->fail('Se esperaba la falla sintética.');
        } catch (\Illuminate\Database\QueryException $e) {
            $this->assertSame($before, $this->sections());
            $this->assertSame('ORIGINAL', DB::table('profesionalizacion.tbl_empleados')->value('nombre'));
            $this->assertSame(self::CURP, DB::table('profesionalizacion.tbl_cv_tokens_acceso')->value('curp'));
        }
    }

    public function test_guest_and_users_without_active_reviewer_role_cannot_edit(): void
    {
        DB::table('profesionalizacion.rel_usuario_rol')->update(['activo' => 0]);
        $this->patchJson('/api/revisor/empleados/1', ['datos_personales' => ['nombres' => 'NO']])->assertForbidden();
        Auth::logout();
        $this->patchJson('/api/revisor/empleados/1', ['datos_personales' => ['nombres' => 'NO']])->assertUnauthorized();
        $this->assertSame('ORIGINAL', DB::table('profesionalizacion.tbl_empleados')->value('nombre'));
    }

    public function test_role_one_can_correct_data_but_the_editor_cannot_override_approval_or_folio(): void
    {
        DB::table('profesionalizacion.rel_usuario_rol')->update(['id_rol' => 1]);
        $this->patchJson('/api/revisor/empleados/1', ['datos_personales' => ['nombres' => 'CORREGIDO']])->assertOk();
        $this->patchJson('/api/revisor/empleados/1', ['datos_personales' => ['nombres' => 'NO GUARDAR'], 'estatus_cv' => 4, 'folio_cv' => '100'])
            ->assertUnprocessable()->assertJsonValidationErrors(['estatus_cv', 'folio_cv']);
        $this->assertSame('CORREGIDO', DB::table('profesionalizacion.tbl_empleados')->value('nombre'));
        $this->assertSame('99', DB::table('profesionalizacion.tbl_empleados')->value('folio_cv'));
    }

    public function test_reviewer_rejects_future_dates_and_can_edit_unrelated_data_with_a_legacy_date(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-07 12:00:00', 'America/Mexico_City'));
        $this->patchJson('/api/revisor/empleados/1', ['datos_personales' => ['fecha_inicio' => '2026-12-16']])
            ->assertUnprocessable()->assertJsonValidationErrors('datos_personales.fecha_inicio');
        DB::table('profesionalizacion.tbl_empleados')->update(['fecha_inicio_puesto' => '2020-01-15']);
        $this->patchJson('/api/revisor/empleados/1', ['datos_personales' => ['nombres' => 'CORREGIDO']])
            ->assertOk()->assertJsonPath('empleado.nombre', 'CORREGIDO')->assertJsonPath('empleado.fecha_inicio_puesto', '2020-01-15');
        $this->travelBack();
    }

    private function sections(): array
    {
        return array_map(fn ($table) => json_encode(DB::table('profesionalizacion.'.$table)->get()), [
            'tbl_cv_experiencia_laboral', 'tbl_cv_estudios_academicos', 'tbl_cv_cursos_capacitaciones',
        ]);
    }
}
