import Link from "next/link";
import SearchBox from "@/components/SearchBox";

export default function NotFound() {
  return (
    <>
      <h1>Página não encontrada</h1>
      <p>Talvez o código ainda não esteja na base. Tente buscar pela marcação:</p>
      <SearchBox />
      <p style={{ marginTop: 16 }}><Link href="/codigo-smd/">Ver todos os códigos</Link></p>
    </>
  );
}
