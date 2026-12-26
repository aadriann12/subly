import { identity, pool } from "@/lib/auth";
import { redirect } from "next/navigation";
import Workspace from "./workspace";
export default async function Panel({ admin = false }: { admin?: boolean }) {
  const u = await identity();
  if (!u) redirect("/auth/login");
  if (
    admin &&
    !(
      await pool.query(
        "select 1 from sc.user_roles join sc.profiles on uid=id where uid=$1 and role='admin' and not suspended",
        [u.id],
      )
    ).rowCount
  )
    redirect("/panel");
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
