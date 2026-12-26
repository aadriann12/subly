export default function manifest() {
  return {
    name: "Subly",
    short_name: "Subly",
    start_url: "/panel",
    display: "standalone",
    background_color: "#ffffff",
    theme_color: "#00895e",
    icons: [192, 512].map((n) => ({
      src: "/" + n + ".png",
      sizes: n + "x" + n,
      type: "image/png",
    })),
  };
}
