import Login from "./form";
import { configured } from "../../../lib/auth";
export const dynamic = "force-dynamic";
export default async function Page({
  searchParams,
}: {
  searchParams: Promise<{ lang?: string; error?: string }>;
}) {
  const params = await searchParams;
  return (
    <Login
      available={configured}
      english={params.lang === "en"}
      expired={params.error === "session"}
      googleError={params.error === "google"}
    />
  );
}
