import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import vm from 'node:vm'
import { parse } from '@vue/compiler-sfc'
import { transformSync } from 'esbuild'
import * as state from '../resources/js/app/registro/registroState.js'

const stored = () => ({
  empleado: { curp: 'PAAA900101HDFRRN01', correo: 'prueba@example.test', nombre: 'PRUEBA', estatus_cv: 3,
    nacionalidad: 'NACIONAL', id_puesto: 1, puesto_label: 'PUESTO', puesto_actual: 'ESPECIFICO',
    id_unidad_adscripcion: 2, area_adscripcion: 'UNIDAD - COORDINACION', fecha_inicio_puesto: '2020-01-01T00:00:00.000Z' },
  experiencias: [{ fecha_inicio: '2020-02-01', puesto: 'EXPERIENCIA', campo_experiencia: 'CAMPO', sector: 'PUBLICO' }],
  estudios: { institucion: 'UNIVERSIDAD', id_pais: 1, pais: 'MEXICO', id_nivel_estudios: 2, nivel: 'LICENCIATURA',
    numero_cedula: '000123', carrera_especifica: 'MEDICINA', carrera_generica: 'SALUD', area_estudios: 'AREA' },
  cursos: [{ periodo: '01/01/2025 - 31/01/2025', nombre_curso: 'CURSO', institucion: 'INSTITUCION' }],
})

const source = parse(readFileSync(new URL('../resources/js/app/registro/RegistroWizard.vue', import.meta.url), 'utf8')).descriptor.script.content
const compiled = transformSync(source, { format: 'cjs' }).code

function wizard(props = {}) {
  const calls = []
  const axios = {
    get: async (url) => {
      if (url.includes('coordinaciones-por-unidad')) return { data: [{ id: 7, nombre: 'COORDINACION' }] }
      if (url.includes('carreras-genericas')) return { data: [{ id: 4, nombre: 'SALUD' }] }
      if (url.includes('areas-estudio-por-carrera')) return { data: [{ id: 5, nombre: 'AREA' }] }
      throw new Error(`URL inesperada: ${url}`)
    },
    post: async (url, payload) => { calls.push({ url, payload }); return { data: { ok: true } } },
    patch: async (url, payload) => { calls.push({ url, payload }); return { data: stored() } },
  }
  const sandbox = { module: { exports: {} }, require: (name) => {
    if (name.includes('axios')) return axios
    if (name.includes('registroState')) return state
    if (name.includes('/url')) return { BASE_URL: '' }
    if (name === 'sweetalert2') return { fire: async () => {} }
    throw new Error(`Import inesperado: ${name}`)
  } }
  vm.runInNewContext(compiled, sandbox)
  const component = sandbox.module.exports.default
  const instance = Object.assign(component.data.call(props), props)
  const events = []
  instance.$emit = (event, payload) => events.push({ event, payload })
  for (const [key, method] of Object.entries(component.methods)) instance[key] = method.bind(instance)
  for (const [key, computed] of Object.entries(component.computed)) {
    const get = typeof computed === 'function' ? computed : computed.get
    Object.defineProperty(instance, key, { configurable: true, get: get.bind(instance), set: computed.set?.bind(instance) })
  }
  instance.catalogos.puestos = [{ id: 1, nombre: 'PUESTO' }]
  instance.catalogos.puestosEspecificos = [{ id: 8, nombre: 'ESPECIFICO' }]
  instance.catalogos.unidades = [{ id: 2, nombre: 'UNIDAD' }]
  instance.catalogos.paises = [{ id: 1, nombre: 'MEXICO' }]
  instance.catalogos.nivelesEstudio = [{ id: 2, nombre: 'LICENCIATURA' }]
  instance.catalogos.carrerasEspecificas = [{ id: 3, nombre: 'MEDICINA' }]
  instance.irPaso = (paso) => { instance.pasoActual = paso }
  instance.mostrarMensaje = () => {}
  instance.mostrarSwalExito = async () => {}
  instance.mostrarSwalFinal = async () => {}
  return { instance, calls, axios, events }
}

test('recupera todas las secciones y reconstruye catálogos de registros anteriores', async () => {
  const { instance } = wizard()
  await instance.restaurarRegistro(stored())
  assert.equal(instance.form.experiencias[0].campo, 'CAMPO')
  assert.equal(instance.form.experiencias[0].sector, 'PÚBLICO')
  assert.equal(instance.form.fecha_inicio, '2020-01-01')
  assert.equal(instance.form.id_puesto_especifico, 8)
  assert.equal(instance.form.id_coordinacion, 7)
  assert.equal(instance.form.area_adscripcion, 'UNIDAD - COORDINACION')
  assert.equal(instance.form.estudios.id_carrera_especifica, 3)
  assert.equal(instance.form.estudios.id_carrera_generica, 4)
  assert.equal(instance.form.estudios.id_area_estudios, 5)
  assert.equal(instance.form.cursos[0].fecha_inicio, '2025-01-01')
  assert.equal(instance.form.cursos[0].fecha_fin, '2025-01-31')
})

test('solo envía la sección editada y conserva cursos al finalizar', async () => {
  const { instance, calls } = wizard()
  await instance.restaurarRegistro(stored())
  instance.form.nombres = 'NOMBRE ACTUALIZADO'
  await instance.guardarDatosPersonales()
  await instance.guardarExperiencias()
  await instance.guardarEstudios()
  await instance.guardarCursos(true)
  assert.equal(calls.length, 2)
  assert.equal(calls[0].url, '/api/cv/datos-personales')
  assert.equal(calls[0].payload.nombres, 'NOMBRE ACTUALIZADO')
  assert.equal(calls[1].url, '/api/cv/cursos')
  assert.equal(Object.hasOwn(calls[1].payload, 'cursos'), false)
  assert.equal(instance.form.experiencias[0].puesto, 'EXPERIENCIA')
})

test('avanzar sin cambios no reescribe ninguna sección ni exige recapturar datos antiguos', async () => {
  const { instance, calls } = wizard()
  const data = stored()
  delete data.empleado.nacionalidad
  await instance.restaurarRegistro(data)
  await instance.guardarDatosPersonales()
  await instance.guardarExperiencias()
  await instance.guardarEstudios()
  await instance.guardarCursos(false)
  assert.equal(calls.length, 0)
  assert.equal(instance.pasoActual, 5)
})

test('reconstruye la coordinación aunque el catálogo tenga distintas mayúsculas y acentos', async () => {
  const { instance } = wizard()
  instance.catalogos.unidades = [{ id: 2, nombre: 'Unidád' }]
  const data = stored()
  data.empleado.area_adscripcion = 'UNIDAD - COORDINACION'
  await instance.restaurarRegistro(data)
  assert.equal(instance.form.id_coordinacion, 7)
  assert.equal(instance.form.area_adscripcion, 'UNIDAD - COORDINACION')
})

test('reingresar otra persona no arrastra datos del expediente anterior', async () => {
  const { instance } = wizard()
  await instance.restaurarRegistro(stored())
  await instance.restaurarRegistro({ empleado: { curp: 'OTRA', correo: 'otra@example.test' } })
  assert.equal(instance.form.curp, 'OTRA')
  assert.equal(instance.form.estudios.numero_cedula, '')
  assert.equal(instance.form.experiencias[0].puesto, '')
  assert.equal(instance.form.cursos[0].nombre, '')
  assert.equal(instance.form.id_coordinacion, null)
})

test('espera los catálogos iniciales antes de restaurar las selecciones', async () => {
  const { instance } = wizard()
  let finish
  instance.catalogosListos = new Promise((resolve) => { finish = resolve })
  const loading = instance.restaurarRegistro(stored())
  assert.equal(instance.form.nombres, '')
  finish()
  await loading
  assert.equal(instance.form.id_coordinacion, 7)
})

test('conserva periodos históricos y permite editar el nombre del curso', async () => {
  const { instance, calls } = wizard()
  const data = stored()
  data.cursos[0].periodo = 'ENERO DE 2020'
  await instance.restaurarRegistro(data)
  instance.form.cursos[0].nombre = 'CURSO CORREGIDO'
  await instance.guardarCursos(false)
  assert.equal(calls[0].payload.cursos[0].periodo, 'ENERO DE 2020')
  assert.equal(calls[0].payload.cursos[0].nombre, 'CURSO CORREGIDO')
})

test('conserva etiquetas retiradas de los catálogos al editar estudios', async () => {
  const { instance, calls } = wizard()
  const data = stored()
  data.estudios.carrera_especifica = 'CARRERA HISTORICA'
  data.estudios.carrera_generica = 'GENERICA HISTORICA'
  data.estudios.area_estudios = 'AREA HISTORICA'
  await instance.restaurarRegistro(data)
  assert.equal(instance.comboLabel(instance.catalogos.carrerasEspecificas, instance.form.estudios.id_carrera_especifica), 'CARRERA HISTORICA')
  instance.form.estudios.numero_cedula = '999'
  await instance.guardarEstudios()
  assert.equal(calls[0].payload.carrera_especifica, 'CARRERA HISTORICA')
  assert.equal(calls[0].payload.id_carrera_especifica, null)
})

test('interpreta periodos con fechas válidas sin convertir fechas imposibles', () => {
  assert.deepEqual(state.fechasDelPeriodo('2025-01-01 - 2025-01-31'), { fecha_inicio: '2025-01-01', fecha_fin: '2025-01-31' })
  assert.deepEqual(state.fechasDelPeriodo('31/02/2025 - 01/03/2025'), { fecha_inicio: '', fecha_fin: '' })
  assert.deepEqual(state.fechasDelPeriodo('2024'), { fecha_inicio: '', fecha_fin: '' })
})

test('seleccionar mes y día construye la fecha de inicio y recupera el día guardado', async () => {
  const { instance } = wizard()
  const data = stored()
  data.empleado.fecha_inicio_puesto = '2020-02-16'
  await instance.restaurarRegistro(data)
  assert.equal(instance.mesInicioPuesto, '2020-02')
  assert.equal(instance.diaInicioPuesto, '16')
  instance.mesInicioPuesto = '2021-03'
  assert.equal(instance.form.fecha_inicio, '2021-03-16')
  instance.diaInicioPuesto = '01'
  assert.equal(instance.form.fecha_inicio, '2021-03-01')
  instance.mesInicioPuesto = ''
  assert.equal(instance.form.fecha_inicio, '')
})

test('la interfaz impide guardar un día distinto a 1 o 16 y acepta su corrección', async () => {
  const { instance, calls } = wizard()
  await instance.restaurarRegistro(stored())
  instance.form.fecha_inicio = '2020-01-15'
  const messages = []
  instance.mostrarMensaje = (tipo, texto) => messages.push({ tipo, texto })
  await instance.guardarDatosPersonales()
  assert.equal(calls.length, 0)
  assert.match(messages[0].texto, /día 1 o 16/)
  instance.diaInicioPuesto = '16'
  await instance.guardarDatosPersonales()
  assert.equal(calls.length, 1)
  assert.equal(calls[0].payload.fecha_inicio, '2020-01-16')
})

test('las fechas históricas con otro día se muestran sin alterarlas automáticamente', async () => {
  const { instance, calls } = wizard()
  const data = stored()
  data.empleado.fecha_inicio_puesto = '2020-02-15'
  await instance.restaurarRegistro(data)
  assert.equal(instance.diaInicioPuesto, '15')
  assert.equal(instance.form.fecha_inicio, '2020-02-15')
  assert.match(instance.mensajeFechaInicioPuesto, /día 1 o 16/)
  await instance.guardarDatosPersonales()
  assert.equal(calls.length, 0)
})

test('la validación de ingreso mantiene el límite de hoy y usa la fecha de México', () => {
  assert.equal(state.fechaActualMexico(new Date('2026-12-08T03:00:00Z')), '2026-12-07')
  for (const fecha of ['', '2024-02-01', '2024-02-16', '2026-12-01']) {
    assert.equal(state.errorFechaInicioPuesto(fecha, '2026-12-07'), '')
  }
  for (const fecha of ['2026-12-02', '2026-11-15', '2026-11-30', '2026-13-01']) {
    assert.match(state.errorFechaInicioPuesto(fecha, '2026-12-07'), /día 1 o 16/)
  }
  assert.match(state.errorFechaInicioPuesto('2026-12-16', '2026-12-07'), /posterior a hoy/)
  assert.match(state.errorFechaInicioPuesto('2027-01-01', '2026-12-07'), /posterior a hoy/)
})

test('el revisor puede guardar cambios de todas las secciones por el ID del empleado', async () => {
  const { instance, calls, events } = wizard({ modoRevisor: true, empleadoId: 15 })
  await instance.restaurarRegistro(stored())
  instance.editorListo = true
  instance.form.curp = 'PAAA900101HDFRRN02'
  instance.form.nombres = 'NOMBRE CORREGIDO'
  instance.form.experiencias[0].puesto = 'PUESTO CORREGIDO'
  instance.form.estudios.numero_cedula = '999'
  instance.form.cursos[0].nombre = 'CURSO CORREGIDO'
  await instance.guardarCorreccionesRevisor(null, true)
  assert.equal(calls.length, 1)
  assert.equal(calls[0].url, '/api/revisor/empleados/15')
  assert.equal(calls[0].payload.datos_personales.curp, 'PAAA900101HDFRRN02')
  assert.equal(calls[0].payload.experiencias[0].puesto, 'PUESTO CORREGIDO')
  assert.equal(calls[0].payload.estudios.numero_cedula, '999')
  assert.equal(calls[0].payload.cursos[0].nombre, 'CURSO CORREGIDO')
  assert.equal(Object.hasOwn(calls[0].payload, 'estatus_cv'), false)
  assert.equal(events.filter((event) => event.event === 'guardado').length, 1)
  assert.equal(events.filter((event) => event.event === 'cerrar').length, 1)
  assert.equal(instance.tieneCambiosPendientes, false)
})

test('corregir un nombre no reenvía fechas ni secciones históricas que no se editaron', async () => {
  const { instance, calls } = wizard({ modoRevisor: true, empleadoId: 15 })
  const data = stored()
  data.empleado.fecha_inicio_puesto = '2020-01-15'
  await instance.restaurarRegistro(data)
  instance.editorListo = true
  instance.form.nombres = 'CORREGIDO'
  await instance.guardarDatosPersonales()
  assert.deepEqual(JSON.parse(JSON.stringify(calls[0].payload)), { datos_personales: { nombres: 'CORREGIDO' } })
  assert.equal(instance.pasoActual, 3)
})

test('un error de validación conserva las correcciones pendientes sin cerrar el editor', async () => {
  const { instance, axios, events } = wizard({ modoRevisor: true, empleadoId: 15 })
  await instance.restaurarRegistro(stored())
  instance.editorListo = true
  instance.form.curp = 'PAAA900101HDFRRN02'
  axios.patch = async () => { throw { response: { data: { errors: { 'datos_personales.curp': ['CURP duplicada.'] } } } } }
  const mensajes = []
  instance.mostrarMensaje = (tipo, texto) => mensajes.push(texto)
  await instance.guardarCorreccionesRevisor(null, true)
  assert.equal(instance.form.curp, 'PAAA900101HDFRRN02')
  assert.equal(instance.tieneCambiosPendientes, true)
  assert.equal(mensajes[0], 'CURP duplicada.')
  assert.equal(events.some((event) => event.event === 'cerrar'), false)
  instance.form.fecha_inicio = '2020-01-15'
  assert.equal(instance.tieneCambiosPendientes, true)
})

test('el revisor puede quitar la última experiencia y curso y eliminar estudios expresamente', async () => {
  const { instance, calls } = wizard({ modoRevisor: true, empleadoId: 15 })
  await instance.restaurarRegistro(stored())
  instance.editorListo = true
  instance.eliminarExperiencia(0)
  instance.eliminarCurso(0)
  instance.form.estudios = instance.estudiosVacios()
  await instance.guardarCorreccionesRevisor()
  assert.deepEqual(JSON.parse(JSON.stringify(calls[0].payload)), { experiencias: [], estudios: null, cursos: [] })
})

test('el revisor puede salir sin cambios sin volver a guardar ni enviar el expediente', async () => {
  const { instance, calls, events } = wizard({ modoRevisor: true, empleadoId: 15 })
  await instance.restaurarRegistro(stored())
  instance.editorListo = true
  await instance.guardarCursos(true)
  assert.equal(calls.length, 0)
  assert.equal(events.some((event) => event.event === 'cerrar'), true)
})

test('un cambio posterior al envío no se marca como guardado ni cierra la edición', async () => {
  const { instance, axios, events } = wizard({ modoRevisor: true, empleadoId: 15 })
  await instance.restaurarRegistro(stored())
  instance.editorListo = true
  instance.form.nombres = 'ENVIADO'
  let finish
  axios.patch = () => new Promise((resolve) => { finish = resolve })
  const saving = instance.guardarCorreccionesRevisor(null, true)
  instance.form.nombres = 'CAMBIO POSTERIOR'
  finish({ data: stored() })
  await saving
  assert.equal(instance.tieneCambiosPendientes, true)
  assert.equal(events.some((event) => event.event === 'cerrar'), false)
})

test('cambiar el puesto general permite corregir un puesto específico anterior', async () => {
  const { instance, calls } = wizard({ modoRevisor: true, empleadoId: 15 })
  await instance.restaurarRegistro(stored())
  instance.editorListo = true
  instance.catalogos.puestos.push({ id: 2, nombre: 'NUEVO PUESTO' })
  instance.selectPuesto({ id: 2, nombre: 'NUEVO PUESTO' })
  await instance.guardarCorreccionesRevisor()
  assert.equal(calls[0].payload.datos_personales.id_puesto, 2)
  assert.equal(calls[0].payload.datos_personales.id_puesto_especifico, null)
  assert.equal(calls[0].payload.datos_personales.puesto_actual, 'NUEVO PUESTO')
})
