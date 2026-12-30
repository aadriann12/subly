import { GeistSans } from "geist/font/sans";
import "./style.css";
import "./panel.css";
export const metadata = {
  title: "Subly · Tus suscripciones",
  description: "Gestiona pagos recurrentes y descubre cómo ahorrar.",
  icons: { icon: "/mark.svg", apple: "/192.png" },
};
export const dynamic = "force-dynamic";
export default function Layout({ children }: { children: React.ReactNode }) {
  return (
    <html lang="es" className={GeistSans.className}>
      <body>{children}</body>
    </html>
  );
}
