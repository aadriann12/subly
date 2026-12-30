import { redirect } from "next/navigation";
import { configured } from "../lib/auth";
import { verifiedSession } from "../lib/gateway";
import Landing from "./landing";

export default async function Page({
  searchParams,
}: {
  searchParams: Promise<{ error?: string }>;
}) {
  const failed = !!(await searchParams).error;
  if (!failed && configured && (await verifiedSession())) {
    redirect("/panel");
  }
  return <Landing failed={failed} />;
}
