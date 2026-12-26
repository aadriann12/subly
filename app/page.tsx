import Landing from "./landing";
export default async function Page({
  searchParams,
}: {
  searchParams: Promise<{ error?: string }>;
}) {
  return <Landing failed={!!(await searchParams).error} />;
}
