// Nomes completos de encapsulamentos que aparecem na mesma linha que o código impresso.
// O cache antigo também contém SOT-23/SOT-89 sem o S por causa da normalização do prefixo.
export function ehNomeDePacote(nome) {
  const compacto = String(nome).toUpperCase().replace(/[\s-]/g, "");
  return /^(?:(?:TSSOP|SSOP|MSOP|SOP|SOIC|PDIP|DFNW?|QFN|SOT)\d+|SOD\d+F?|SC(?:59|70|88)|OT(?:23|89|223|323|363|523|563))$/.test(compacto);
}
