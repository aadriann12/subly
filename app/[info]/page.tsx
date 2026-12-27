import { notFound } from "next/navigation";
import { Brand } from "../ui";
const pages = {
  privacidad: [
    "Privacidad · Privacy",
    "Supabase Auth gestiona tu correo y contraseña. Subly identifica tu cuenta por su identificador de usuario. Conservamos tus preferencias, servicios, movimientos seleccionados y archivos en Supabase para prestar el servicio hasta que los elimines. Vercel aloja la aplicación. Si activas avisos, Resend o el proveedor push procesan las entregas. No conectamos bancos. Solo se comparten con el grupo los datos que publicas en él. Exporta o elimina tu cuenta desde Configuración. Las copias del proveedor pueden tener plazos adicionales.",
    "Supabase Auth handles your email and password. Subly uses your account ID. Supabase stores your entries until deletion. Vercel hosts the app. Optional alerts use Resend or push providers. No bank connections. Export or erase your account in Settings.",
  ],
  terminos: [
    "Términos · Terms",
    "Subly organiza información introducida por ti. Las previsiones, conversiones y sugerencias son estimaciones. Comprueba los importes y cancela directamente con cada proveedor. No procesamos pagos ni garantizamos ahorros. No introduzcas credenciales ni datos bancarios sensibles. Comparte únicamente información autorizada.",
    "Forecasts and exchange rates are estimates. Check charges and cancel with your provider. We do not process payments. Never enter credentials or sensitive banking details. Only share authorized data.",
  ],
  contacto: [
    "Contacto · Contact",
    "Puedes enviar una incidencia desde Configuración. Para consultas de privacidad utiliza el contacto publicado por el operador.",
    "Send a report in Settings. For privacy requests use the operator contact.",
  ],
};
export default async function Info({
  params,
}: {
  params: Promise<{ info: string }>;
}) {
  const { info } = await params;
  if (!Object.hasOwn(pages, info)) notFound();
  const [title, es, en] = pages[info as keyof typeof pages],
    mail = process.env.NEXT_PUBLIC_CONTACT;
  return (
    <main className="wrap section">
      <Brand />
      <h1>{title}</h1>
      <p>{es}</p>
      <p lang="en">{en}</p>
      {mail ? (
        <a href={"mailto:" + mail}>{mail}</a>
      ) : (
        <p>
          Contacto del operador pendiente de configuración · Operator contact
          pending
        </p>
      )}
    </main>
  );
}
