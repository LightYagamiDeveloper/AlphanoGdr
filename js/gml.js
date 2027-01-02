function CreateGMLHelper(obj)
{
	const tools=[
		['Titolo','GMLT'],
		['Paragrafo','GMLP'],
		['Grassetto','GMLB'],
		['Corsivo','GMLC'],
		['Centrato','GMLCE'],
		['Colore del Testo','GMLTC'],
		['Immagine','GMLI'],
		['Collegamento','GMLLNK'],
		['Colore di Sfondo','GMLBGC'],
		['Immagine di Sfondo','GMLBGI'],
		['Tabella','GMLTBL'],
		['Riga di Tabella','GMLRG'],
		['Colonna di Tabella','GMLCL'],
		['Citazione','GMLQ'],
		['Scegli Colore','ApriScegliColore'],
		['Anteprima','ApriAnteprima']
	];
	const bar=document.createElement('span');
	bar.className='gml-toolbar';
	for(const [title,fn] of tools)
	{
		const link=document.createElement('button');
		link.type='button';
		link.title=title;
		link.addEventListener('click',()=>{
			const action=gmlActions[fn];
			if(typeof action!=='function'){return;}
			if(fn==='ApriScegliColore'){action();}else{action(obj);}
		});
		const img=document.createElement('img');
		img.src='/assets/placeholder.svg';
		img.setAttribute('border','0');
		img.alt=title;
		link.appendChild(img);
		bar.appendChild(link);
	}
	const anchor=document.currentScript;
	if(anchor){anchor.before(bar);}else {document.body.appendChild(bar);}
}

function Inserisci(obj,txt)
{
	const tmp = obj.scrollTop;
	if(document.selection)
	{
		obj.focus();
		const sel = document.selection.createRange();
		sel.text = txt;
	}
	else if(obj.selectionStart || obj.selectionStart == "0") obj.value = obj.value.substring(0, obj.selectionStart) + txt + obj.value.substring(obj.selectionEnd, obj.value.length);
	obj.focus();
	obj.scrollTop = tmp;
}

const gmlActions = {
	ApriScegliColore()
	{
		window.open("/vari/colori.html","GColorChooser","toolbar=no,location=no,directories=no,status=no,menubar=no,scrollbars=yes,resizable=no,width=300,height=100");
	},
	ApriAnteprima(obj)
	{
		window.open("","GAnteprimaGML","toolbar=no,location=no,directories=no,status=no,menubar=no,scrollbars=yes,resizable=no,width=800,height=600");
		const objform = document.createElement("FORM");
		objform.id = "frmAnteprimaGML";
		objform.method = "POST";
		objform.action = "/vari/anteprimagml.php";
		objform.target = "GAnteprimaGML";
		document.body.appendChild(objform);
		//textarea e non input altrimenti alcuni browser non sono contenti e non so perche'
		const objtext = document.createElement("TEXTAREA");
		objtext.name = "testo";
		objtext.value = obj.value;
		objform.appendChild(objtext);
		objform.submit();
		objform.remove();
	},
	GMLT(obj)
	{
		const tmp = prompt("Inserisci il Titolo","");
		if(tmp.length) Inserisci(obj,"[t]" + tmp + "[/t]");
	},
	GMLP(obj)
	{
		Inserisci(obj,"[p][/p]");
	},
	GMLB(obj)
	{
		Inserisci(obj,"[b][/b]");
	},
	GMLC(obj)
	{
		Inserisci(obj,"[c][/c]");
	},
	GMLCE(obj)
	{
		Inserisci(obj,"[ce][/ce]");
	},
	GMLTC(obj)
	{
		const tmp = prompt("Inserisci il colore del testo","");
		if(tmp.length) Inserisci(obj,"[tc " + tmp + "][/tc]");
	},
	GMLI(obj)
	{
		const tmp = prompt("Inserisci l'URL dell'immagine","");
		if(tmp.length)
		{
			const tmp2 = prompt("Inserisci altezza e larghezza dell'immagine divisi da una x (lascia vuoto se non le vuoi specificare)","");
			if(tmp2.length) Inserisci(obj,"[i " + tmp2 + "]" + tmp + "[/i]");
			else Inserisci(obj,"[i]" + tmp + "[/i]");
		}
	},
	GMLLNK(obj)
	{
		const tmp = prompt("Inserisci l'URL della pagina da collegare","");
		if(tmp.length)
		{
			const tmp2 = prompt("Inserisci il testo del collegamento (lascia vuoto se vuoi usare l'URL)","");
			if(tmp2.length) Inserisci(obj,"[lnk " + tmp + "]" + tmp2 + "[/lnk]");
			else Inserisci(obj,"[lnk]" + tmp + "[/lnk]");
		}
	},
	GMLBGC(obj)
	{
		const tmp = prompt("Inserisci il colore di sfondo","");
		if(tmp.length) Inserisci(obj,"[bgc " + tmp + "][/bgc]");
	},
	GMLBGI(obj)
	{
		const tmp = prompt("Inserisci l'URL dell'immagine di sfondo","");
		if(tmp.length) Inserisci(obj,"[bgi " + tmp + "][/bgi]");
	},
	GMLTBL(obj)
	{
		const tmp = prompt("Inserisci altezza e larghezza della tabella divisi da una x (lascia vuoto se non le vuoi specificare)","");
		if(tmp.length) Inserisci(obj,"[tbl " + tmp + "][/tbl]");
		else Inserisci(obj,"[tbl][/tbl]");
	},
	GMLRG(obj)
	{
		Inserisci(obj,"[rg][/rg]");
	},
	GMLCL(obj)
	{
		const tmp = prompt("Inserisci il numero di colonne da occupare in larghezza (lascia vuoto se non lo vuoi specificare)","");
		if(tmp.length) Inserisci(obj,"[cl " + tmp + "][/cl]");
		else Inserisci(obj,"[cl][/cl]");
	},
	GMLQ(obj)
	{
		const tmp = prompt("Inserisci il nome del Personaggio che vuoi citare","");
		if(tmp.length) Inserisci(obj,"[q " + tmp + "][/q]");
	}
};
