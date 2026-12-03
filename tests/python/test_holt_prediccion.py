from __future__ import annotations

import importlib.util
import json
import sqlite3
import tempfile
import unittest
from contextlib import closing
from datetime import date
from pathlib import Path
from unittest.mock import patch


SCRIPT = Path(__file__).parents[2] / "python" / "holt_prediccion.py"
SPEC = importlib.util.spec_from_file_location("holt_prediccion", SCRIPT)
assert SPEC and SPEC.loader
holt_prediccion = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(holt_prediccion)


def avanzar_mes(inicio: date, desplazamiento: int) -> tuple[int, int]:
    indice = inicio.year * 12 + inicio.month - 1 + desplazamiento
    return indice // 12, indice % 12 + 1


class MotorPredictivoTest(unittest.TestCase):
    def setUp(self) -> None:
        temporal = tempfile.NamedTemporaryFile(suffix=".sqlite", delete=False)
        temporal.close()
        self.db_path = Path(temporal.name)
        conexion = sqlite3.connect(self.db_path)
        try:
            conexion.execute(
                """
                CREATE TABLE conteos_membresia (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    iglesia_id INTEGER NOT NULL,
                    anio INTEGER NOT NULL,
                    mes INTEGER NOT NULL,
                    total_activos INTEGER NOT NULL,
                    estado TEXT NOT NULL,
                    es_sintetico INTEGER NOT NULL DEFAULT 0
                )
                """
            )
            conexion.commit()
        finally:
            conexion.close()

    def tearDown(self) -> None:
        self.db_path.unlink(missing_ok=True)

    def poblar(
        self,
        meses: int = 36,
        sintetico: bool = True,
        omitir: set[tuple[int, int]] | None = None,
    ) -> None:
        omitir = omitir or set()
        filas = []
        for indice_mes in range(meses):
            anio, mes = avanzar_mes(date(2023, 1, 1), indice_mes)
            for iglesia in range(1, 25):
                if (indice_mes, iglesia) in omitir:
                    continue
                filas.append(
                    (
                        iglesia,
                        anio,
                        mes,
                        80 + iglesia + indice_mes,
                        "validado",
                        int(sintetico),
                    )
                )
        conexion = sqlite3.connect(self.db_path)
        try:
            conexion.executemany(
                """
                INSERT INTO conteos_membresia
                    (iglesia_id, anio, mes, total_activos, estado, es_sintetico)
                VALUES (?, ?, ?, ?, ?, ?)
                """,
                filas,
            )
            conexion.commit()
        finally:
            conexion.close()

    def test_aplica_protocolo_temporal_y_cuatro_metodos(self) -> None:
        self.poblar()
        serie = holt_prediccion.obtener_serie_distrital(str(self.db_path))

        compuerta = holt_prediccion.verificar_compuerta(serie)
        evaluacion = holt_prediccion.validacion_temporal(serie)

        self.assertTrue(compuerta["aprobada"])
        self.assertFalse(compuerta["aprobada_para_validacion_real"])
        self.assertEqual(
            evaluacion["protocolo"]["numero_origenes_desarrollo"], 7
        )
        self.assertEqual(len(evaluacion["registros_desarrollo"]), 7 * 6 * 4)
        self.assertEqual(len(evaluacion["registros_comprobacion_final"]), 6 * 4)
        self.assertEqual(len(evaluacion["resumen_comprobacion_final"]), 4)
        self.assertEqual(len(evaluacion["resumen_por_horizonte"]), 6 * 4)
        self.assertTrue(evaluacion["evaluacion_completa"])

    def test_datos_sinteticos_solo_generan_prueba_funcional(self) -> None:
        self.poblar(sintetico=True)

        resultado = holt_prediccion.ejecutar_pronostico(str(self.db_path), 6)

        self.assertEqual(resultado["estado"], "evaluado")
        self.assertEqual(resultado["modo_datos"], "prueba_funcional")
        self.assertEqual(len(resultado["pronosticos"]), 6)
        self.assertIn("no validan precision real", resultado["observaciones"])

    def test_calcula_proyecciones_futuras_de_referencia_en_los_mismos_meses(self) -> None:
        self.poblar()

        resultado = holt_prediccion.ejecutar_pronostico(str(self.db_path), 6)

        proyecciones = resultado["pronosticos_por_metodo"]
        self.assertEqual(set(proyecciones), {"ultimo_valor", "suavizamiento_simple", "regresion_lineal"})
        periodos = [punto["periodo"] for punto in resultado["pronosticos"]]
        for puntos in proyecciones.values():
            self.assertEqual([punto["periodo"] for punto in puntos], periodos)
        self.assertEqual([punto["valor"] for punto in proyecciones["ultimo_valor"]], [3060.0] * 6)
        self.assertEqual(
            [punto["valor"] for punto in proyecciones["regresion_lineal"]],
            [3084.0, 3108.0, 3132.0, 3156.0, 3180.0, 3204.0],
        )

    def test_rechaza_un_corte_que_no_incluye_las_24_iglesias(self) -> None:
        self.poblar(omitir={(20, 24)})
        serie = holt_prediccion.obtener_serie_distrital(str(self.db_path))

        compuerta = holt_prediccion.verificar_compuerta(serie)

        self.assertFalse(compuerta["aprobada"])
        self.assertIn("24 iglesias", compuerta["motivo"])
        self.assertEqual(
            compuerta["cortes_con_cobertura_incompleta"][0][
                "iglesias_reportadas"
            ],
            23,
        )

    def test_rechaza_discontinuidad_sin_inventar_el_mes_faltante(self) -> None:
        self.poblar(meses=37, omitir={(12, iglesia) for iglesia in range(1, 25)})
        serie = holt_prediccion.obtener_serie_distrital(str(self.db_path))

        compuerta = holt_prediccion.verificar_compuerta(serie)

        self.assertEqual(len(serie), 36)
        self.assertFalse(compuerta["aprobada"])
        self.assertIn("no se imputan", compuerta["motivo"].lower())
        self.assertEqual(compuerta["periodos_faltantes"], ["2024-01"])

    def test_un_fallo_de_holt_se_informa_y_no_se_sustituye(self) -> None:
        self.poblar()
        serie = holt_prediccion.obtener_serie_distrital(str(self.db_path))

        def fallar(_entrenamiento, _horizonte):
            raise RuntimeError("fallo controlado de Holt")

        with patch.dict(
            holt_prediccion.PRONOSTICADORES, {"holt": fallar}, clear=False
        ):
            evaluacion = holt_prediccion.validacion_temporal(serie)

        self.assertFalse(evaluacion["evaluacion_completa"])
        self.assertTrue(
            all(
                registro["metodo"] != "holt"
                for registro in evaluacion["registros_desarrollo"]
            )
        )
        self.assertTrue(
            any(
                error["metodo"] == "holt"
                and "fallo controlado" in error["mensaje"]
                for error in evaluacion["errores_ajuste"]
            )
        )

    def test_acepta_serie_json_exportada_por_laravel(self) -> None:
        self.poblar(sintetico=False)
        serie = holt_prediccion.obtener_serie_distrital(str(self.db_path))
        filas = serie.drop(columns=["periodo"]).to_dict(orient="records")
        entrada = self.db_path.with_suffix(".json")
        entrada.write_text(json.dumps({"serie": filas}), encoding="utf-8")
        self.addCleanup(entrada.unlink, missing_ok=True)

        resultado = holt_prediccion.ejecutar_pronostico_json(str(entrada), 6)

        self.assertEqual(resultado["estado"], "evaluado")
        self.assertEqual(resultado["modo_datos"], "evaluacion_real")
        self.assertEqual(len(resultado["pronosticos"]), 6)

    def test_24_meses_ajustan_horizonte_sin_exigir_36(self) -> None:
        self.poblar(meses=24, sintetico=False)

        resultado = holt_prediccion.ejecutar_pronostico(str(self.db_path), 6)

        self.assertEqual(resultado["estado"], "evaluado")
        protocolo = resultado["evaluacion_temporal"]["protocolo"]
        self.assertEqual(protocolo["horizonte_solicitado"], 6)
        self.assertEqual(protocolo["horizonte_por_origen"], 3)
        self.assertEqual(protocolo["meses_comprobacion_final"], 3)
        self.assertEqual(len(resultado["pronosticos"]), 3)
        self.assertTrue(any("Se solicitaron 6 meses" in x for x in resultado["advertencias"]))

    def test_la_historia_corta_conserva_consulta_sin_inventar_validacion(self) -> None:
        self.poblar(meses=19, sintetico=False)

        resultado = holt_prediccion.ejecutar_pronostico(str(self.db_path), 1)

        self.assertEqual(resultado["estado"], "no_evaluable")
        self.assertIn("no es un minimo universal", resultado["error"])
        self.assertNotIn("pronosticos", resultado)

    def test_cortes_cerrados_sin_validacion_no_alimentan_holt(self) -> None:
        self.poblar(meses=24)
        with closing(sqlite3.connect(self.db_path)) as conexion:
            conexion.execute("UPDATE conteos_membresia SET estado = 'cerrado'")
            conexion.commit()

        serie = holt_prediccion.obtener_serie_distrital(str(self.db_path))

        self.assertTrue(serie.empty)

    def test_rechaza_doble_conteo_aunque_haya_24_iglesias_distintas(self) -> None:
        self.poblar()
        with closing(sqlite3.connect(self.db_path)) as conexion:
            conexion.execute("""
                INSERT INTO conteos_membresia
                    (iglesia_id, anio, mes, total_activos, estado, es_sintetico)
                VALUES (1, 2023, 1, 100, 'validado', 0)
            """)
            conexion.commit()

        compuerta = holt_prediccion.verificar_compuerta(
            holt_prediccion.obtener_serie_distrital(str(self.db_path))
        )

        self.assertFalse(compuerta["aprobada"])
        self.assertIn("una sola vez", compuerta["motivo"])

    def test_rechaza_cambios_de_iglesias_con_igual_numero_de_reportes(self) -> None:
        self.poblar()
        with closing(sqlite3.connect(self.db_path)) as conexion:
            conexion.execute("UPDATE conteos_membresia SET iglesia_id = 25 WHERE iglesia_id = 24 AND anio = 2023 AND mes = 1")
            conexion.commit()

        compuerta = holt_prediccion.verificar_compuerta(
            holt_prediccion.obtener_serie_distrital(str(self.db_path))
        )

        self.assertFalse(compuerta["aprobada"])
        self.assertIn("identidad de las iglesias", compuerta["motivo"])

    def test_rechaza_json_sin_identidades_aunque_declare_cobertura_completa(self) -> None:
        self.poblar(sintetico=False)
        serie = holt_prediccion.obtener_serie_distrital(str(self.db_path))
        filas = serie.drop(columns=["periodo", "iglesias_incluidas"]).to_dict(orient="records")
        entrada = self.db_path.with_suffix(".json")
        entrada.write_text(json.dumps({"serie": filas}), encoding="utf-8")
        self.addCleanup(entrada.unlink, missing_ok=True)

        resultado = holt_prediccion.ejecutar_pronostico_json(str(entrada), 6)

        self.assertEqual(resultado["estado"], "no_evaluable")
        self.assertIn("Falta la identidad", resultado["error"])
        self.assertNotIn("pronosticos", resultado)

    def test_rechaza_identidades_excedentes_aunque_haya_24_distintas(self) -> None:
        self.poblar()
        serie = holt_prediccion.obtener_serie_distrital(str(self.db_path))
        serie["iglesias_incluidas"] = serie["iglesias_incluidas"].map(lambda ids: ids + [ids[0]])

        compuerta = holt_prediccion.verificar_compuerta(serie)

        self.assertFalse(compuerta["aprobada"])
        self.assertIn("cobertura declarada", compuerta["motivo"])

    def test_rechaza_identidades_que_no_son_enteros_positivos(self) -> None:
        self.poblar()
        serie = holt_prediccion.obtener_serie_distrital(str(self.db_path))
        for identidad in (True, 1.4, 0):
            invalida = serie.copy()
            invalida.at[0, "iglesias_incluidas"] = [identidad, *range(2, 25)]
            with self.subTest(identidad=identidad), self.assertRaisesRegex(ValueError, "enteros positivos"):
                holt_prediccion.preparar_serie_distrital(invalida)

    def test_validacion_no_usa_meses_futuros_al_ajustar_cada_origen(self) -> None:
        self.poblar(meses=24)
        serie = holt_prediccion.obtener_serie_distrital(str(self.db_path))
        entradas = []

        def registrar(entrenamiento, horizonte):
            entradas.append(entrenamiento.copy())
            return [entrenamiento[-1]] * horizonte

        with patch.dict(holt_prediccion.PRONOSTICADORES, {"holt": registrar}):
            evaluacion = holt_prediccion.validacion_temporal(serie, 3)

        self.assertEqual([len(x) for x in entradas], [18, 21])
        self.assertEqual(entradas[0][-1], serie.iloc[17]["total_activos"])
        self.assertEqual(entradas[1][-1], serie.iloc[20]["total_activos"])
        for fila in evaluacion["registros_comprobacion_final"]:
            self.assertGreater(fila["periodo_objetivo"], fila["periodo_origen"])

    def test_error_de_ajuste_en_desarrollo_impide_comparacion_desigual(self) -> None:
        self.poblar()
        serie = holt_prediccion.obtener_serie_distrital(str(self.db_path))

        def fallar_primera_ventana(entrenamiento, horizonte):
            if len(entrenamiento) == 18:
                raise RuntimeError("ventana fallida")
            return [entrenamiento[-1]] * horizonte

        with patch.dict(holt_prediccion.PRONOSTICADORES, {"holt": fallar_primera_ventana}):
            evaluacion = holt_prediccion.validacion_temporal(serie)

        self.assertEqual(len(evaluacion["resumen_comprobacion_final"]), 4)
        self.assertFalse(evaluacion["evaluacion_completa"])

    def test_rechaza_mes_duplicado_y_conteos_invalidos_de_entrada(self) -> None:
        self.poblar()
        serie = holt_prediccion.obtener_serie_distrital(str(self.db_path))
        for columna, valor in [("mes", 13), ("total_activos", float("nan")), ("total_activos", -1), ("total_activos", 1.5)]:
            invalida = serie.copy()
            invalida.loc[0, columna] = valor
            with self.subTest(columna=columna, valor=valor), self.assertRaises(ValueError):
                holt_prediccion.preparar_serie_distrital(invalida)
        duplicada = serie.iloc[[0, 0]].copy()
        with self.assertRaisesRegex(ValueError, "mismo mes"):
            holt_prediccion.preparar_serie_distrital(duplicada)

    def test_resultado_conserva_serie_versionada_sin_intervalos_inventados(self) -> None:
        self.poblar(sintetico=False)

        resultado = holt_prediccion.ejecutar_pronostico(str(self.db_path), 1)

        self.assertEqual(len(resultado["trazabilidad"]["version_serie_sha256"]), 64)
        self.assertTrue(resultado["trazabilidad"]["cobertura_por_identidad_verificada"])
        self.assertIsNone(resultado["pronosticos"][0]["intervalo_aproximado_inferior"])
        self.assertIsNone(resultado["pronosticos"][0]["intervalo_aproximado_superior"])


if __name__ == "__main__":
    unittest.main()
