const fechaISO = (valor) => String(valor || '').slice(0, 10)
const normalizar = (valor) => String(valor || '').trim().normalize('NFD').replace(/[\u0300-\u036f]/g, '').toUpperCase()

export const experienciaVacia = () => ({ fecha_inicio: '', fecha_termino: '', sector: '', puesto: '', institucion: '', campo: '' })
export const cursoVacio = () => ({ fecha_inicio: '', fecha_fin: '', periodo: '', nombre: '', institucion: '' })

export function fechaActualMexico(fecha = new Date()) {
  const partes = new Intl.DateTimeFormat('en', {
    timeZone: 'America/Mexico_City', year: 'numeric', month: '2-digit', day: '2-digit',
  }).formatToParts(fecha)
  const valor = (tipo) => partes.find((parte) => parte.type === tipo).value
  return `${valor('year')}-${valor('month')}-${valor('day')}`
}

export function errorFechaInicioPuesto(fecha, limite = fechaActualMexico()) {
  if (!fecha) return ''
  if (!/^(?!0000)\d{4}-(0[1-9]|1[0-2])-(01|16)$/.test(fecha)) {
    return 'La fecha de inicio en el puesto solo puede ser el día 1 o 16 de cada mes.'
  }
  return fecha > limite ? 'La fecha de inicio en el puesto no puede ser posterior a hoy.' : ''
}

export function fechasDelPeriodo(periodo) {
  const partes = String(periodo || '').match(/^(\d{2})\/(\d{2})\/(\d{4})\s*-\s*(\d{2})\/(\d{2})\/(\d{4})$/)
  const iso = String(periodo || '').match(/^(\d{4}-\d{2}-\d{2})\s+-\s+(\d{4}-\d{2}-\d{2})$/)
  const fechas = partes ? [`${partes[3]}-${partes[2]}-${partes[1]}`, `${partes[6]}-${partes[5]}-${partes[4]}`] : iso?.slice(1)
  if (!fechas || fechas.some((fecha) => {
    const parsed = new Date(`${fecha}T00:00:00Z`)
    return Number.isNaN(parsed.getTime()) || parsed.toISOString().slice(0, 10) !== fecha
  })) return { fecha_inicio: '', fecha_fin: '' }
  return { fecha_inicio: fechas[0], fecha_fin: fechas[1] }
}

export function formularioDesdeRegistro({ empleado = {}, experiencias = [], estudios = null, cursos = [] }) {
  const est = estudios || {}
  return {
    curp: empleado.curp || '', correo: empleado.correo || '', nacionalidad: empleado.nacionalidad || '',
    nombres: empleado.nombre || '', primer_apellido: empleado.primer_apellido || '', segundo_apellido: empleado.segundo_apellido || '',
    puesto_actual: empleado.puesto_actual || '', fecha_inicio: fechaISO(empleado.fecha_inicio_puesto),
    area_adscripcion: empleado.area_adscripcion || '', id_puesto: empleado.id_puesto ?? null,
    id_puesto_especifico: empleado.id_puesto_especifico ?? null, id_unidad: empleado.id_unidad_adscripcion ?? null,
    id_coordinacion: empleado.id_coordinacion ?? null,
    experiencias: experiencias.length ? experiencias.map((exp) => ({
      fecha_inicio: fechaISO(exp.fecha_inicio), fecha_termino: fechaISO(exp.fecha_termino),
      sector: normalizar(exp.sector) === 'PUBLICO' ? 'PÚBLICO' : exp.sector || '',
      puesto: exp.puesto || '', institucion: exp.institucion || '', campo: exp.campo_experiencia || '',
    })) : [experienciaVacia()],
    estudios: {
      institucion: est.institucion || '', id_pais: est.id_pais ?? null, pais: est.pais || '',
      id_nivel_estudios: est.id_nivel_estudios ?? null, nivel: est.nivel || '', numero_cedula: est.numero_cedula || '',
      id_carrera_especifica: est.id_carrera_especifica ?? null, carrera_especifica: est.carrera_especifica || '',
      id_carrera_generica: est.id_carrera_generica ?? null, carrera_generica: est.carrera_generica || '',
      id_area_estudios: est.id_area_estudios ?? null, area_estudios: est.area_estudios || '',
    },
    cursos: cursos.length ? cursos.map((curso) => ({
      ...fechasDelPeriodo(curso.periodo), periodo: curso.periodo || '',
      nombre: curso.nombre_curso || '', institucion: curso.institucion || '',
    })) : [cursoVacio()],
  }
}

// Conserva también etiquetas históricas que ya no aparecen en los catálogos activos.
export function restaurarOpcion(opciones, id, texto) {
  const opcion = opciones.find((item) => id != null && String(item.id) === String(id)) ||
    opciones.find((item) => texto && normalizar(item.nombre) === normalizar(texto))
  if (opcion) return opcion.id
  if (!texto) return id ?? null
  const guardado = id ?? `guardado:${texto}`
  opciones.push({ id: guardado, nombre: texto })
  return guardado
}

export function seccionesFormulario(form) {
  const { experiencias, estudios, cursos, ...datosPersonales } = form
  return Object.fromEntries(Object.entries({ datosPersonales, experiencias, estudios, cursos })
    .map(([nombre, datos]) => [nombre, JSON.stringify(datos)]))
}

export const idPersistible = (valor) => /^\d+$/.test(String(valor ?? '')) ? Number(valor) : null

export function correccionesDesdeFormulario(form, guardadas) {
  const actuales = seccionesFormulario(form)
  const payload = {}
  if (actuales.datosPersonales !== guardadas.datosPersonales) {
    const anteriores = JSON.parse(guardadas.datosPersonales || '{}')
    const personales = JSON.parse(actuales.datosPersonales)
    const cambios = {}
    for (const [campo, valor] of Object.entries(personales)) {
      if (valor === anteriores[campo]) continue
      if (campo === 'fecha_inicio') {
        const error = errorFechaInicioPuesto(valor)
        if (error) throw new Error(error)
      }
      const columna = campo === 'id_unidad' ? 'id_unidad_adscripcion' : campo
      cambios[columna] = campo.startsWith('id_') ? idPersistible(valor) : valor === '' ? null : valor
    }
    payload.datos_personales = cambios
  }
  if (actuales.experiencias !== guardadas.experiencias) {
    payload.experiencias = form.experiencias.map((exp) => ({ ...exp }))
  }
  if (actuales.estudios !== guardadas.estudios) {
    payload.estudios = Object.values(form.estudios).some((valor) => valor != null && valor !== '')
      ? Object.fromEntries(Object.entries(form.estudios).map(([campo, valor]) => [campo, campo.startsWith('id_') ? idPersistible(valor) : valor || null]))
      : null
  }
  if (actuales.cursos !== guardadas.cursos) {
    const dmy = (fecha) => fecha.split('-').reverse().join('/')
    payload.cursos = form.cursos.filter((curso) => Object.values(curso).some(Boolean)).map((curso) => {
      if (Boolean(curso.fecha_inicio) !== Boolean(curso.fecha_fin) || (curso.fecha_inicio && curso.fecha_fin < curso.fecha_inicio)) {
        throw new Error('Revisa las fechas del curso: captura ambas y ordena la fecha inicial antes de la final.')
      }
      return {
        periodo: curso.fecha_inicio && curso.fecha_fin ? `${dmy(curso.fecha_inicio)} - ${dmy(curso.fecha_fin)}` : curso.periodo,
        nombre: curso.nombre, institucion: curso.institucion,
      }
    })
  }
  return payload
}
