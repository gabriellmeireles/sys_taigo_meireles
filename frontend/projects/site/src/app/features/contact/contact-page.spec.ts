import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideRouter } from '@angular/router';
import { ContactPage } from './contact-page';

describe('ContactPage', () => {
  let http: HttpTestingController;

  async function setup() {
    TestBed.configureTestingModule({
      imports: [ContactPage],
      providers: [provideRouter([]), provideHttpClient(), provideHttpClientTesting()],
    });
    http = TestBed.inject(HttpTestingController);
    const fixture = TestBed.createComponent(ContactPage);
    fixture.detectChanges();
    await fixture.whenStable();
    http.match(() => true).forEach((r) => r.flush({ data: null })); // página "contato"
    return { fixture, el: fixture.nativeElement as HTMLElement };
  }

  function type(el: HTMLElement, selector: string, value: string) {
    const input = el.querySelector<HTMLInputElement | HTMLTextAreaElement>(selector)!;
    input.value = value;
    input.dispatchEvent(new Event('input'));
    input.dispatchEvent(new Event('blur'));
  }

  it('não envia com campos inválidos e mostra o resumo de erros', async () => {
    const { fixture, el } = await setup();
    el.querySelector<HTMLButtonElement>('button[type="submit"]')!.click();
    fixture.detectChanges();

    expect(el.querySelector('[role="alert"]')?.textContent).toContain('Informe seu nome.');
    expect(el.querySelectorAll('.ui-field__error').length).toBe(3); // nome, e-mail, mensagem
    http.expectNone((r) => r.method === 'POST');
  });

  it('envia com idioma, tempo de preenchimento e armadilha vazia; mostra o sucesso', async () => {
    const { fixture, el } = await setup();
    type(el, 'input[formControlName="name"]', 'Maria Souza');
    type(el, 'input[formControlName="email"]', 'maria@exemplo.com');
    type(el, 'textarea[formControlName="message"]', 'Gostaria de saber mais sobre as obras.');
    el.querySelector<HTMLButtonElement>('button[type="submit"]')!.click();

    const req = http.expectOne((r) => r.method === 'POST' && r.url.endsWith('/api/v1/public/contact-messages'));
    expect(req.request.body).toMatchObject({
      name: 'Maria Souza', email: 'maria@exemplo.com', phone: null, locale: 'pt-BR', website: '', artwork: null,
    });
    expect(typeof req.request.body.elapsed_ms).toBe('number');
    req.flush({ data: { received: true } }, { status: 201, statusText: 'Created' });
    fixture.detectChanges();

    expect(el.textContent).toContain('Mensagem enviada');
    expect(el.textContent).toContain('enviamos uma confirmação para maria@exemplo.com');
  });

  it('em erro mantém o que foi digitado e avisa', async () => {
    const { fixture, el } = await setup();
    type(el, 'input[formControlName="name"]', 'Maria Souza');
    type(el, 'input[formControlName="email"]', 'maria@exemplo.com');
    type(el, 'textarea[formControlName="message"]', 'Gostaria de saber mais sobre as obras.');
    el.querySelector<HTMLButtonElement>('button[type="submit"]')!.click();
    http.expectOne((r) => r.method === 'POST').flush({}, { status: 429, statusText: 'Too Many Requests' });
    fixture.detectChanges();

    expect(el.querySelector('.tm-contact__error')?.textContent).toContain('Muitas mensagens');
    expect(el.querySelector<HTMLInputElement>('input[formControlName="name"]')!.value).toBe('Maria Souza');
  });
});
