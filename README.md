# ada-ucv
ADA es un proyecto de asistencia técnica y pedagógica para docentes que utilizan el Campus Virtual de la Universidad Central de Venezuela. Su propósito es ofrecer orientación contextualizada sobre Moodle y apoyar la generación de bancos de preguntas en formatos XML/GIFT, rúbricas y guías instruccionales.

La arquitectura propuesta integra una interfaz en Moodle, un servicio intermedio desarrollado con Python y FastAPI, un modelo de lenguaje y un componente de validación de salidas. Su operación se limita a los espacios autorizados de la Facultad de Ciencias.

El docente conserva la responsabilidad de revisar los recursos y realizar la configuración final de las actividades. ADA no actúa de forma autónoma en Moodle: solo guarda las preguntas y rúbricas que el docente revisó y confirmó con el botón «Publicar en Moodle», siempre con los permisos del propio docente. Esta función está en evaluación, viene desactivada y la habilita la administración; sin ella, el docente descarga el archivo y lo importa.

Estado: desarrollo inicial, como parte del Trabajo Especial de Grado de Juan Luis Fernández Abreu, Escuela de Computación, Facultad de Ciencias, UCV.
