@extends('layouts.app')

@section('content')
    @include('partials.page-banner', [
        'title' => 'Müşteri Yorumları',
        'subtitle' => 'Montajını yaptığımız müşterilerimizin deneyimleri. Bizimle çalıştıysanız siz de yazın.',
        'breadcrumbs' => [['name' => 'Ana Sayfa', 'url' => url('/')], ['name' => 'Müşteri Yorumları', 'url' => route('testimonials.index')]],
    ])

    @if ($testimonials->isNotEmpty())
        <section class="section bg-mist">
            <div class="container">
                <div class="row g-4">
                    @foreach ($testimonials as $t)
                        <div class="col-md-6 col-lg-4">
                            <div class="testimonial-card">
                                <div class="stars" aria-label="{{ $t->rating }} / 5">{{ str_repeat('★', $t->rating) }}<span class="opacity-25">{{ str_repeat('★', 5 - $t->rating) }}</span></div>
                                <p>“{{ $t->comment }}”</p>
                                <strong>{{ $t->name }}</strong>
                                <span>{{ collect([$t->location, $t->service?->title])->filter()->implode(' · ') }}</span>
                            </div>
                        </div>
                    @endforeach
                </div>
                @if ($testimonials->hasPages())
                    <div class="mt-4">{{ $testimonials->links() }}</div>
                @endif
            </div>
        </section>
    @endif

    <section class="section" id="yorum-yaz">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-lg-8">
                    <div class="quote-form-card">
                        <h2 class="h3 mb-1">Yorum Yazın</h2>
                        <p class="text-muted mb-4">Montajını yaptığımız bir müşterimizseniz deneyiminizi paylaşın. Yorumunuz kontrol edildikten sonra yayınlanır.</p>

                        @if (session('review_sent'))
                            <div class="alert alert-success" role="status">
                                <strong>Teşekkür ederiz!</strong> Yorumunuz bize ulaştı; kontrol edildikten sonra bu sayfada yayınlanacak.
                            </div>
                        @endif

                        @if ($errors->any())
                            <div class="alert alert-danger" role="alert">
                                <strong>Formda eksik veya hatalı alanlar var:</strong>
                                <ul class="mb-0 mt-1">
                                    @foreach ($errors->all() as $error)
                                        <li>{{ $error }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        <form method="POST" action="{{ route('testimonials.store') }}" data-recaptcha id="reviewForm" novalidate>
                            @csrf
                            <div class="d-none" aria-hidden="true"><label>Web sitesi<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>

                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label required" for="review-name">Adınız</label>
                                    <input type="text" class="form-control @error('name') is-invalid @enderror" id="review-name" name="name" value="{{ old('name') }}" maxlength="60" placeholder="Örn: Ayşe K." required autocomplete="name">
                                    <div class="form-text">Sitede bu şekilde görünür; soyadınızın yalnız baş harfini yazabilirsiniz.</div>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label required" for="review-rating">Puanınız</label>
                                    <select class="form-select @error('rating') is-invalid @enderror" id="review-rating" name="rating" required>
                                        @foreach ([5 => '★★★★★ Çok memnun kaldım', 4 => '★★★★ Memnun kaldım', 3 => '★★★ Fena değil', 2 => '★★ Memnun kalmadım', 1 => '★ Hiç memnun kalmadım'] as $value => $label)
                                            <option value="{{ $value }}" @selected((string) old('rating', '5') === (string) $value)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="review-district">İlçe</label>
                                    <select class="form-select @error('district_id') is-invalid @enderror" id="review-district" name="district_id">
                                        <option value="">Seçin (isteğe bağlı)</option>
                                        @foreach ($districts as $district)
                                            <option value="{{ $district->id }}" @selected((string) old('district_id') === (string) $district->id)>{{ $district->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="review-service">Aldığınız hizmet</label>
                                    <select class="form-select @error('service_id') is-invalid @enderror" id="review-service" name="service_id">
                                        <option value="">Seçin (isteğe bağlı)</option>
                                        @foreach ($services as $service)
                                            <option value="{{ $service->id }}" @selected((string) old('service_id') === (string) $service->id)>{{ $service->title }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-12">
                                    <label class="form-label required" for="review-comment">Yorumunuz</label>
                                    <textarea class="form-control @error('comment') is-invalid @enderror" id="review-comment" name="comment" rows="4" minlength="20" maxlength="1000" required placeholder="Örn: Gardırobumuzu aynı gün kurdular, kapakları ayarlayıp duvara sabitlediler.">{{ old('comment') }}</textarea>
                                </div>
                                <div class="col-12">
                                    <label class="form-label" for="review-contact">Telefon veya e-posta <span class="text-muted fw-normal">(yayınlanmaz)</span></label>
                                    <input type="text" class="form-control @error('contact') is-invalid @enderror" id="review-contact" name="contact" value="{{ old('contact') }}" maxlength="150" autocomplete="tel">
                                    <div class="form-text">İsteğe bağlı; yalnız yorumun gerçek bir müşterimize ait olduğunu doğrulamak için.</div>
                                </div>
                                <div class="col-12">
                                    <div class="form-check">
                                        <input class="form-check-input @error('consent') is-invalid @enderror" type="checkbox" name="consent" value="1" id="review-consent" @checked(old('consent')) required>
                                        <label class="form-check-label" for="review-consent">
                                            Yorumumun adımla birlikte sitede yayınlanmasını kabul ediyorum.
                                            @if ($kvkkPage)
                                                <a href="{{ $kvkkPage->url }}" target="_blank">{{ $kvkkPage->title }}</a>
                                            @endif
                                        </label>
                                    </div>
                                </div>
                                <div class="col-12">
                                    @include('partials.recaptcha')
                                </div>
                                <div class="col-12 pt-2">
                                    <button type="submit" class="btn btn-orange btn-lg"><i class="fa-solid fa-paper-plane"></i>Yorumu Gönder</button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection
