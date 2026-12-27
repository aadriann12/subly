import { session, backend } from "@/lib/gateway";
import { redirect } from "next/navigation";
import Workspace from "./workspace";
export default async function Panel({ admin = false }: { admin?: boolean }) {
  const current = await session();
  if (!current) redirect("/auth/login");
  const response = await backend("/session", current.token).catch(() => null);
  if (!response?.ok) redirect("/auth/login?error=session");
  const profile = await response.json();
  if (profile.uid !== current.user.id) redirect("/auth/login?error=session");
  if (admin && !profile.admin) redirect("/panel");
  const u = current.user;
  return (
    <Workspace
      admin={admin}
      user={{
        name: u.user_metadata.full_name || "",
        photo: u.user_metadata.avatar_url || "",
      }}
    />
  );
}
