import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import { provideHttpClientTesting } from '@angular/common/http/testing';
import { provideRouter } from '@angular/router';
import { App } from './app';

describe('App (site)', () => {
  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [App],
      providers: [provideRouter([]), provideHttpClient(), provideHttpClientTesting()],
    }).compileComponents();
  });

  it('tem link para pular direto ao conteúdo, cabeçalho e rodapé', async () => {
    const fixture = TestBed.createComponent(App);
    await fixture.whenStable();
    const el = fixture.nativeElement as HTMLElement;
    expect(el.querySelector('a.ui-skip-link')?.getAttribute('href')).toBe('#conteudo');
    expect(el.querySelector('main#conteudo')).toBeTruthy();
    expect(el.querySelector('tm-site-header nav a[href="/pt/galeria"]')).toBeTruthy();
    expect(el.querySelector('tm-site-footer')).toBeTruthy();
  });
});
