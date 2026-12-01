--
-- PostgreSQL database dump
--

\restrict AzwomFN6tMLfKpixg4uHeGw2XRGYpwfeUZxghjGvkW3VJblHq0G98BsxGugWs7F

-- Dumped from database version 17.12 (Postgres.app)
-- Dumped by pg_dump version 17.12 (Postgres.app)

-- Started on 2026-12-01 12:14:52 WIB

SET statement_timeout = 0;
SET lock_timeout = 0;
SET idle_in_transaction_session_timeout = 0;
SET transaction_timeout = 0;
SET client_encoding = 'UTF8';
SET standard_conforming_strings = on;
SELECT pg_catalog.set_config('search_path', '', false);
SET check_function_bodies = false;
SET xmloption = content;
SET client_min_messages = warning;
SET row_security = off;

SET default_tablespace = '';

SET default_table_access_method = heap;

--
-- TOC entry 220 (class 1259 OID 16876)
-- Name: aturan_diskon; Type: TABLE; Schema: public; Owner: aqila
--

CREATE TABLE public.aturan_diskon (
    id_diskon character varying(50) NOT NULL,
    jenis_diskon character varying(100) NOT NULL,
    periode_mulai date NOT NULL,
    periode_selesai date NOT NULL,
    syarat text,
    nilai_diskon numeric(12,2) NOT NULL,
    CONSTRAINT aturan_diskon_nilai_diskon_check CHECK ((nilai_diskon >= (0)::numeric))
);


ALTER TABLE public.aturan_diskon OWNER TO aqila;

--
-- TOC entry 229 (class 1259 OID 16959)
-- Name: broker; Type: TABLE; Schema: public; Owner: aqila
--

CREATE TABLE public.broker (
    id_pengguna character varying(50) NOT NULL,
    no_telepon character varying(20) NOT NULL,
    persentase_komisi numeric(5,2) NOT NULL,
    CONSTRAINT broker_persentase_komisi_check CHECK ((persentase_komisi = 10.00))
);


ALTER TABLE public.broker OWNER TO aqila;

--
-- TOC entry 221 (class 1259 OID 16884)
-- Name: denda_kapasitas; Type: TABLE; Schema: public; Owner: aqila
--

CREATE TABLE public.denda_kapasitas (
    id_denda character varying(50) NOT NULL,
    tarif_denda numeric(12,2) NOT NULL,
    keterangan text,
    id_villa character varying(50) NOT NULL,
    CONSTRAINT denda_kapasitas_tarif_denda_check CHECK ((tarif_denda >= (0)::numeric))
);


ALTER TABLE public.denda_kapasitas OWNER TO aqila;

--
-- TOC entry 236 (class 1259 OID 17069)
-- Name: deposit; Type: TABLE; Schema: public; Owner: aqila
--

CREATE TABLE public.deposit (
    id_reservasi character varying(50) NOT NULL,
    no_deposit integer NOT NULL,
    jumlah numeric(12,2) NOT NULL,
    status_deposit character varying(50) NOT NULL,
    potongan numeric(12,2) NOT NULL,
    CONSTRAINT deposit_jumlah_check CHECK ((jumlah >= (0)::numeric)),
    CONSTRAINT deposit_potongan_check CHECK ((potongan >= (0)::numeric))
);


ALTER TABLE public.deposit OWNER TO aqila;

--
-- TOC entry 231 (class 1259 OID 16996)
-- Name: detail_fasilitas; Type: TABLE; Schema: public; Owner: aqila
--

CREATE TABLE public.detail_fasilitas (
    id_reservasi character varying(50) NOT NULL,
    no_urut integer NOT NULL,
    id_fasilitas character varying(50) NOT NULL,
    jumlah integer NOT NULL,
    biaya numeric(12,2) NOT NULL,
    CONSTRAINT detail_fasilitas_biaya_check CHECK ((biaya >= (0)::numeric)),
    CONSTRAINT detail_fasilitas_jumlah_check CHECK ((jumlah > 0))
);


ALTER TABLE public.detail_fasilitas OWNER TO aqila;

--
-- TOC entry 232 (class 1259 OID 17013)
-- Name: detail_layanan; Type: TABLE; Schema: public; Owner: aqila
--

CREATE TABLE public.detail_layanan (
    id_reservasi character varying(50) NOT NULL,
    no_urut integer NOT NULL,
    id_layanan character varying(50) NOT NULL,
    jumlah integer NOT NULL,
    subtotal numeric(12,2) NOT NULL,
    CONSTRAINT detail_layanan_jumlah_check CHECK ((jumlah > 0)),
    CONSTRAINT detail_layanan_subtotal_check CHECK ((subtotal >= (0)::numeric))
);


ALTER TABLE public.detail_layanan OWNER TO aqila;

--
-- TOC entry 234 (class 1259 OID 17042)
-- Name: diskon_reservasi; Type: TABLE; Schema: public; Owner: aqila
--

CREATE TABLE public.diskon_reservasi (
    id_reservasi character varying(50) NOT NULL,
    id_diskon character varying(50) NOT NULL,
    nilai_diskon numeric(12,2) NOT NULL,
    CONSTRAINT diskon_reservasi_nilai_diskon_check CHECK ((nilai_diskon >= (0)::numeric))
);


ALTER TABLE public.diskon_reservasi OWNER TO aqila;

--
-- TOC entry 218 (class 1259 OID 16854)
-- Name: fasilitas; Type: TABLE; Schema: public; Owner: aqila
--

CREATE TABLE public.fasilitas (
    id_fasilitas character varying(50) NOT NULL,
    nama_fasilitas character varying(100) NOT NULL,
    berbayar boolean NOT NULL,
    biaya numeric(12,2) NOT NULL,
    id_villa character varying(50) NOT NULL,
    CONSTRAINT fasilitas_biaya_check CHECK ((biaya >= (0)::numeric))
);


ALTER TABLE public.fasilitas OWNER TO aqila;

--
-- TOC entry 239 (class 1259 OID 17111)
-- Name: kategori_pengeluaran; Type: TABLE; Schema: public; Owner: aqila
--

CREATE TABLE public.kategori_pengeluaran (
    id_kategori character varying(50) NOT NULL,
    nama_kategori character varying(100) NOT NULL
);


ALTER TABLE public.kategori_pengeluaran OWNER TO aqila;

--
-- TOC entry 238 (class 1259 OID 17093)
-- Name: kerusakan; Type: TABLE; Schema: public; Owner: aqila
--

CREATE TABLE public.kerusakan (
    id_kerusakan character varying(50) NOT NULL,
    deskripsi text NOT NULL,
    tgl_kerusakan date NOT NULL,
    biaya_perbaikan numeric(12,2) NOT NULL,
    penanggung character varying(100) NOT NULL,
    id_villa character varying(50) NOT NULL,
    id_reservasi character varying(50),
    CONSTRAINT kerusakan_biaya_perbaikan_check CHECK ((biaya_perbaikan >= (0)::numeric))
);


ALTER TABLE public.kerusakan OWNER TO aqila;

--
-- TOC entry 237 (class 1259 OID 17081)
-- Name: komisi_broker; Type: TABLE; Schema: public; Owner: aqila
--

CREATE TABLE public.komisi_broker (
    id_reservasi character varying(50) NOT NULL,
    persentase numeric(5,2) NOT NULL,
    jumlah_komisi numeric(12,2) NOT NULL,
    status_bayar character varying(50) NOT NULL,
    tgl_bayar date,
    CONSTRAINT komisi_broker_jumlah_komisi_check CHECK ((jumlah_komisi >= (0)::numeric)),
    CONSTRAINT komisi_broker_persentase_check CHECK ((persentase = 10.00))
);


ALTER TABLE public.komisi_broker OWNER TO aqila;

--
-- TOC entry 241 (class 1259 OID 17139)
-- Name: kompensasi_double_booking; Type: TABLE; Schema: public; Owner: aqila
--

CREATE TABLE public.kompensasi_double_booking (
    id_kompensasi character varying(50) NOT NULL,
    jenis_kompensasi character varying(100) NOT NULL,
    jumlah numeric(12,2) NOT NULL,
    tgl_kompensasi date NOT NULL,
    id_reservasi character varying(50) NOT NULL,
    CONSTRAINT kompensasi_double_booking_jumlah_check CHECK ((jumlah >= (0)::numeric))
);


ALTER TABLE public.kompensasi_double_booking OWNER TO aqila;

--
-- TOC entry 222 (class 1259 OID 16897)
-- Name: layanan_tambahan; Type: TABLE; Schema: public; Owner: aqila
--

CREATE TABLE public.layanan_tambahan (
    id_layanan character varying(50) NOT NULL,
    nama_layanan character varying(100) NOT NULL,
    harga_satuan numeric(12,2) NOT NULL,
    CONSTRAINT layanan_tambahan_harga_satuan_check CHECK ((harga_satuan >= (0)::numeric))
);


ALTER TABLE public.layanan_tambahan OWNER TO aqila;

--
-- TOC entry 242 (class 1259 OID 17150)
-- Name: log_perubahan; Type: TABLE; Schema: public; Owner: aqila
--

CREATE TABLE public.log_perubahan (
    id_log character varying(50) NOT NULL,
    tabel_data character varying(100) NOT NULL,
    id_data character varying(50) NOT NULL,
    aksi character varying(50) NOT NULL,
    waktu timestamp without time zone NOT NULL,
    id_pengguna character varying(50) NOT NULL
);


ALTER TABLE public.log_perubahan OWNER TO aqila;

--
-- TOC entry 235 (class 1259 OID 17058)
-- Name: pembayaran; Type: TABLE; Schema: public; Owner: aqila
--

CREATE TABLE public.pembayaran (
    id_reservasi character varying(50) NOT NULL,
    no_pembayaran integer NOT NULL,
    jenis_pembayaran character varying(50) NOT NULL,
    tgl_pembayaran timestamp without time zone NOT NULL,
    jumlah numeric(12,2) NOT NULL,
    metode character varying(50) NOT NULL,
    CONSTRAINT pembayaran_jumlah_check CHECK ((jumlah >= (0)::numeric))
);


ALTER TABLE public.pembayaran OWNER TO aqila;

--
-- TOC entry 227 (class 1259 OID 16939)
-- Name: pemilik; Type: TABLE; Schema: public; Owner: aqila
--

CREATE TABLE public.pemilik (
    id_pengguna character varying(50) NOT NULL
);


ALTER TABLE public.pemilik OWNER TO aqila;

--
-- TOC entry 240 (class 1259 OID 17116)
-- Name: pengeluaran; Type: TABLE; Schema: public; Owner: aqila
--

CREATE TABLE public.pengeluaran (
    id_pengeluaran character varying(50) NOT NULL,
    tgl_pengeluaran date NOT NULL,
    jumlah numeric(12,2) NOT NULL,
    penanggung_biaya character varying(100) NOT NULL,
    keterangan text,
    id_kategori character varying(50) NOT NULL,
    id_villa character varying(50) NOT NULL,
    id_kerusakan character varying(50),
    CONSTRAINT pengeluaran_jumlah_check CHECK ((jumlah >= (0)::numeric))
);


ALTER TABLE public.pengeluaran OWNER TO aqila;

--
-- TOC entry 226 (class 1259 OID 16930)
-- Name: pengguna; Type: TABLE; Schema: public; Owner: aqila
--

CREATE TABLE public.pengguna (
    id_pengguna character varying(50) NOT NULL,
    nama_pengguna character varying(100) NOT NULL,
    username character varying(50) NOT NULL,
    password character varying(255) NOT NULL,
    peran character varying(50) NOT NULL
);


ALTER TABLE public.pengguna OWNER TO aqila;

--
-- TOC entry 233 (class 1259 OID 17030)
-- Name: perpanjangan_inap; Type: TABLE; Schema: public; Owner: aqila
--

CREATE TABLE public.perpanjangan_inap (
    id_reservasi character varying(50) NOT NULL,
    no_urut integer NOT NULL,
    tgl_checkout_baru timestamp without time zone NOT NULL,
    jumlah_malam integer NOT NULL,
    biaya numeric(12,2) NOT NULL,
    CONSTRAINT perpanjangan_inap_biaya_check CHECK ((biaya >= (0)::numeric)),
    CONSTRAINT perpanjangan_inap_jumlah_malam_check CHECK ((jumlah_malam > 0))
);


ALTER TABLE public.perpanjangan_inap OWNER TO aqila;

--
-- TOC entry 230 (class 1259 OID 16975)
-- Name: reservasi; Type: TABLE; Schema: public; Owner: aqila
--

CREATE TABLE public.reservasi (
    id_reservasi character varying(50) NOT NULL,
    id_villa character varying(50) NOT NULL,
    id_tamu character varying(50) NOT NULL,
    id_pengguna character varying(50) NOT NULL,
    check_in timestamp without time zone NOT NULL,
    check_out timestamp without time zone NOT NULL,
    jumlah_tamu integer NOT NULL,
    status_reservasi character varying(50) NOT NULL,
    CONSTRAINT reservasi_jumlah_tamu_check CHECK ((jumlah_tamu > 0))
);


ALTER TABLE public.reservasi OWNER TO aqila;

--
-- TOC entry 228 (class 1259 OID 16949)
-- Name: staf; Type: TABLE; Schema: public; Owner: aqila
--

CREATE TABLE public.staf (
    id_pengguna character varying(50) NOT NULL,
    jabatan character varying(100) NOT NULL
);


ALTER TABLE public.staf OWNER TO aqila;

--
-- TOC entry 223 (class 1259 OID 16903)
-- Name: tamu; Type: TABLE; Schema: public; Owner: aqila
--

CREATE TABLE public.tamu (
    id_tamu character varying(50) NOT NULL,
    nama_tamu character varying(100) NOT NULL,
    no_telepon character varying(20),
    alamat text
);


ALTER TABLE public.tamu OWNER TO aqila;

--
-- TOC entry 225 (class 1259 OID 16920)
-- Name: tamu_broker; Type: TABLE; Schema: public; Owner: aqila
--

CREATE TABLE public.tamu_broker (
    id_tamu character varying(50) NOT NULL,
    id_broker character varying(50) NOT NULL
);


ALTER TABLE public.tamu_broker OWNER TO aqila;

--
-- TOC entry 224 (class 1259 OID 16910)
-- Name: tamu_langsung; Type: TABLE; Schema: public; Owner: aqila
--

CREATE TABLE public.tamu_langsung (
    id_tamu character varying(50) NOT NULL
);


ALTER TABLE public.tamu_langsung OWNER TO aqila;

--
-- TOC entry 219 (class 1259 OID 16865)
-- Name: tarif; Type: TABLE; Schema: public; Owner: aqila
--

CREATE TABLE public.tarif (
    id_tarif character varying(50) NOT NULL,
    jenis_tarif character varying(50) NOT NULL,
    harga_per_malam numeric(12,2) NOT NULL,
    tgl_mulai date NOT NULL,
    tgl_selesai date NOT NULL,
    id_villa character varying(50) NOT NULL,
    CONSTRAINT tarif_harga_per_malam_check CHECK ((harga_per_malam >= (0)::numeric))
);


ALTER TABLE public.tarif OWNER TO aqila;

--
-- TOC entry 217 (class 1259 OID 16845)
-- Name: villa; Type: TABLE; Schema: public; Owner: aqila
--

CREATE TABLE public.villa (
    id_villa character varying(50) NOT NULL,
    nama_villa character varying(100) NOT NULL,
    alamat text,
    kapasitas_dasar integer NOT NULL,
    kapasitas_maks integer NOT NULL,
    status_villa character varying(50) NOT NULL,
    CONSTRAINT villa_kapasitas_dasar_check CHECK ((kapasitas_dasar > 0)),
    CONSTRAINT villa_kapasitas_maks_check CHECK ((kapasitas_maks > 0))
);


ALTER TABLE public.villa OWNER TO aqila;

--
-- TOC entry 3872 (class 0 OID 16876)
-- Dependencies: 220
-- Data for Name: aturan_diskon; Type: TABLE DATA; Schema: public; Owner: aqila
--

COPY public.aturan_diskon (id_diskon, jenis_diskon, periode_mulai, periode_selesai, syarat, nilai_diskon) FROM stdin;
D001	Diskon Long Stay	2026-01-01	2026-12-31	Minimal menginap 3 malam	300000.00
D002	Diskon Early Booking	2026-01-01	2026-12-31	Pemesanan minimal 30 hari sebelum check-in	200000.00
D003	Diskon Weekday	2026-01-01	2026-12-31	Berlaku untuk pemesanan weekday	150000.00
D004	Diskon Tamu Berulang	2026-01-01	2026-12-31	Berlaku untuk tamu yang pernah menginap	250000.00
D005	Promo Bulan Juni	2026-06-01	2026-06-30	Promo khusus bulan Juni	100000.00
\.


--
-- TOC entry 3881 (class 0 OID 16959)
-- Dependencies: 229
-- Data for Name: broker; Type: TABLE DATA; Schema: public; Owner: aqila
--

COPY public.broker (id_pengguna, no_telepon, persentase_komisi) FROM stdin;
P004	081234567804	10.00
P005	081234567805	10.00
\.


--
-- TOC entry 3873 (class 0 OID 16884)
-- Dependencies: 221
-- Data for Name: denda_kapasitas; Type: TABLE DATA; Schema: public; Owner: aqila
--

COPY public.denda_kapasitas (id_denda, tarif_denda, keterangan, id_villa) FROM stdin;
DN001	600000.00	Denda tetap Rp600.000 sekali per reservasi jika jumlah tamu lebih dari 35 orang.	V001
\.


--
-- TOC entry 3888 (class 0 OID 17069)
-- Dependencies: 236
-- Data for Name: deposit; Type: TABLE DATA; Schema: public; Owner: aqila
--

COPY public.deposit (id_reservasi, no_deposit, jumlah, status_deposit, potongan) FROM stdin;
R001	1	500000.00	dikembalikan	0.00
R002	1	500000.00	dipotong	100000.00
R003	1	500000.00	dikembalikan	0.00
R004	1	500000.00	diterima	0.00
R005	1	500000.00	diterima	0.00
\.


--
-- TOC entry 3883 (class 0 OID 16996)
-- Dependencies: 231
-- Data for Name: detail_fasilitas; Type: TABLE DATA; Schema: public; Owner: aqila
--

COPY public.detail_fasilitas (id_reservasi, no_urut, id_fasilitas, jumlah, biaya) FROM stdin;
R001	1	F002	1	150000.00
R003	1	F002	1	150000.00
R005	1	F002	1	150000.00
R009	1	F002	1	150000.00
\.


--
-- TOC entry 3884 (class 0 OID 17013)
-- Dependencies: 232
-- Data for Name: detail_layanan; Type: TABLE DATA; Schema: public; Owner: aqila
--

COPY public.detail_layanan (id_reservasi, no_urut, id_layanan, jumlah, subtotal) FROM stdin;
R001	1	L001	1	500000.00
R003	1	L003	2	200000.00
R005	1	L005	2	300000.00
R002	1	L002	1	750000.00
R004	1	L004	1	300000.00
R009	1	L003	1	100000.00
\.


--
-- TOC entry 3886 (class 0 OID 17042)
-- Dependencies: 234
-- Data for Name: diskon_reservasi; Type: TABLE DATA; Schema: public; Owner: aqila
--

COPY public.diskon_reservasi (id_reservasi, id_diskon, nilai_diskon) FROM stdin;
R001	D001	300000.00
R002	D003	150000.00
R003	D004	250000.00
R004	D002	200000.00
R005	D001	300000.00
\.


--
-- TOC entry 3870 (class 0 OID 16854)
-- Dependencies: 218
-- Data for Name: fasilitas; Type: TABLE DATA; Schema: public; Owner: aqila
--

COPY public.fasilitas (id_fasilitas, nama_fasilitas, berbayar, biaya, id_villa) FROM stdin;
F001	Kolam Renang	f	0.00	V001
F002	Area BBQ	t	150000.00	V001
F004	Wi-Fi	f	0.00	V001
F005	Lapangan Olahraga	f	0.00	V001
F003	Karaoke	f	0.00	V001
\.


--
-- TOC entry 3891 (class 0 OID 17111)
-- Dependencies: 239
-- Data for Name: kategori_pengeluaran; Type: TABLE DATA; Schema: public; Owner: aqila
--

COPY public.kategori_pengeluaran (id_kategori, nama_kategori) FROM stdin;
K001	Kebersihan
K002	Listrik dan Air
K003	Perawatan Villa
K004	Perlengkapan
K005	Perbaikan Kerusakan
\.


--
-- TOC entry 3890 (class 0 OID 17093)
-- Dependencies: 238
-- Data for Name: kerusakan; Type: TABLE DATA; Schema: public; Owner: aqila
--

COPY public.kerusakan (id_kerusakan, deskripsi, tgl_kerusakan, biaya_perbaikan, penanggung, id_villa, id_reservasi) FROM stdin;
KR001	Kerusakan gelas	2026-10-03	100000.00	tamu	V001	R001
KR002	Kerusakan remote TV	2026-10-07	150000.00	tamu	V001	R002
\.


--
-- TOC entry 3889 (class 0 OID 17081)
-- Dependencies: 237
-- Data for Name: komisi_broker; Type: TABLE DATA; Schema: public; Owner: aqila
--

COPY public.komisi_broker (id_reservasi, persentase, jumlah_komisi, status_bayar, tgl_bayar) FROM stdin;
R002	10.00	500000.00	dibayar	2026-10-08
R004	10.00	600000.00	belum dibayar	\N
\.


--
-- TOC entry 3893 (class 0 OID 17139)
-- Dependencies: 241
-- Data for Name: kompensasi_double_booking; Type: TABLE DATA; Schema: public; Owner: aqila
--

COPY public.kompensasi_double_booking (id_kompensasi, jenis_kompensasi, jumlah, tgl_kompensasi, id_reservasi) FROM stdin;
KB001	Kompensasi Double Booking	1000000.00	2026-10-15	R003
\.


--
-- TOC entry 3874 (class 0 OID 16897)
-- Dependencies: 222
-- Data for Name: layanan_tambahan; Type: TABLE DATA; Schema: public; Owner: aqila
--

COPY public.layanan_tambahan (id_layanan, nama_layanan, harga_satuan) FROM stdin;
L002	Catering	750000.00
L003	Peralatan Memasak	100000.00
L004	Dekorasi Acara	300000.00
L005	Kasur Tambahan	150000.00
L001	Paket BBQ	500000.00
\.


--
-- TOC entry 3894 (class 0 OID 17150)
-- Dependencies: 242
-- Data for Name: log_perubahan; Type: TABLE DATA; Schema: public; Owner: aqila
--

COPY public.log_perubahan (id_log, tabel_data, id_data, aksi, waktu, id_pengguna) FROM stdin;
LOG001	Reservasi	R001	INSERT	2026-09-01 09:00:00	P002
LOG002	Pembayaran	R001	INSERT	2026-09-01 10:00:00	P002
LOG003	Reservasi	R002	UPDATE	2026-10-01 08:00:00	P003
LOG004	Pembayaran	R002	INSERT	2026-10-01 11:00:00	P002
LOG005	Reservasi	R004	INSERT	2026-11-01 08:30:00	P003
\.


--
-- TOC entry 3887 (class 0 OID 17058)
-- Dependencies: 235
-- Data for Name: pembayaran; Type: TABLE DATA; Schema: public; Owner: aqila
--

COPY public.pembayaran (id_reservasi, no_pembayaran, jenis_pembayaran, tgl_pembayaran, jumlah, metode) FROM stdin;
R001	1	DP	2026-09-01 10:00:00	2000000.00	Transfer
R001	2	Pelunasan	2026-09-25 10:00:00	5850000.00	Transfer
R003	1	Pelunasan	2026-11-29 21:28:08	7100000.00	Transfer
\.


--
-- TOC entry 3879 (class 0 OID 16939)
-- Dependencies: 227
-- Data for Name: pemilik; Type: TABLE DATA; Schema: public; Owner: aqila
--

COPY public.pemilik (id_pengguna) FROM stdin;
P001
\.


--
-- TOC entry 3892 (class 0 OID 17116)
-- Dependencies: 240
-- Data for Name: pengeluaran; Type: TABLE DATA; Schema: public; Owner: aqila
--

COPY public.pengeluaran (id_pengeluaran, tgl_pengeluaran, jumlah, penanggung_biaya, keterangan, id_kategori, id_villa, id_kerusakan) FROM stdin;
PG001	2026-10-01	300000.00	villa	Biaya kebersihan villa	K001	V001	\N
PG002	2026-10-05	450000.00	villa	Biaya listrik dan air	K002	V001	\N
PG003	2026-10-08	200000.00	villa	Biaya perawatan villa	K003	V001	\N
PG004	2026-10-10	100000.00	tamu	Penggantian gelas rusak	K005	V001	KR001
PG005	2026-10-12	150000.00	tamu	Penggantian remote TV rusak	K005	V001	KR002
\.


--
-- TOC entry 3878 (class 0 OID 16930)
-- Dependencies: 226
-- Data for Name: pengguna; Type: TABLE DATA; Schema: public; Owner: aqila
--

COPY public.pengguna (id_pengguna, nama_pengguna, username, password, peran) FROM stdin;
P001	Andi Saputra	andi_owner	hash_password_001	pemilik
P002	Budi Santoso	budi_staff	hash_password_002	staf
P003	Citra Lestari	citra_staff	hash_password_003	staf
P004	Dedi Pratama	dedi_broker	hash_password_004	broker
P005	Eka Permata	eka_broker	hash_password_005	broker
\.


--
-- TOC entry 3885 (class 0 OID 17030)
-- Dependencies: 233
-- Data for Name: perpanjangan_inap; Type: TABLE DATA; Schema: public; Owner: aqila
--

COPY public.perpanjangan_inap (id_reservasi, no_urut, tgl_checkout_baru, jumlah_malam, biaya) FROM stdin;
R001	1	2026-10-04 12:00:00	1	2500000.00
\.


--
-- TOC entry 3882 (class 0 OID 16975)
-- Dependencies: 230
-- Data for Name: reservasi; Type: TABLE DATA; Schema: public; Owner: aqila
--

COPY public.reservasi (id_reservasi, id_villa, id_tamu, id_pengguna, check_in, check_out, jumlah_tamu, status_reservasi) FROM stdin;
R001	V001	TM001	P002	2026-10-01 14:00:00	2026-10-03 12:00:00	20	selesai
R003	V001	TM002	P003	2026-10-10 14:00:00	2026-10-12 12:00:00	25	selesai
R005	V001	TM003	P002	2026-11-20 14:00:00	2026-11-22 12:00:00	15	dikonfirmasi
R007	V001	TM004	P003	2026-11-23 14:00:00	2026-11-25 12:00:00	25	dikonfirmasi
R008	V001	TM003	P002	2026-11-30 14:00:00	2026-12-02 12:00:00	35	dikonfirmasi
R002	V001	TM004	P002	2026-12-15 14:00:00	2026-12-16 12:00:00	30	selesai
R004	V001	TM005	P003	2026-12-22 14:00:00	2026-12-23 12:00:00	28	dikonfirmasi
R009	V001	TM001	P003	2026-12-25 14:00:00	2026-12-26 12:00:00	40	dikonfirmasi
\.


--
-- TOC entry 3880 (class 0 OID 16949)
-- Dependencies: 228
-- Data for Name: staf; Type: TABLE DATA; Schema: public; Owner: aqila
--

COPY public.staf (id_pengguna, jabatan) FROM stdin;
P002	Staf Operasional
P003	Staf Administrasi
\.


--
-- TOC entry 3875 (class 0 OID 16903)
-- Dependencies: 223
-- Data for Name: tamu; Type: TABLE DATA; Schema: public; Owner: aqila
--

COPY public.tamu (id_tamu, nama_tamu, no_telepon, alamat) FROM stdin;
TM001	Fajar Nugraha	\N	\N
TM002	Gita Maharani	\N	\N
TM003	Hendra Wijaya	\N	\N
TM004	Intan Permata	\N	\N
TM005	Joko Prasetyo	\N	\N
\.


--
-- TOC entry 3877 (class 0 OID 16920)
-- Dependencies: 225
-- Data for Name: tamu_broker; Type: TABLE DATA; Schema: public; Owner: aqila
--

COPY public.tamu_broker (id_tamu, id_broker) FROM stdin;
TM004	P004
TM005	P005
\.


--
-- TOC entry 3876 (class 0 OID 16910)
-- Dependencies: 224
-- Data for Name: tamu_langsung; Type: TABLE DATA; Schema: public; Owner: aqila
--

COPY public.tamu_langsung (id_tamu) FROM stdin;
TM001
TM002
TM003
\.


--
-- TOC entry 3871 (class 0 OID 16865)
-- Dependencies: 219
-- Data for Name: tarif; Type: TABLE DATA; Schema: public; Owner: aqila
--

COPY public.tarif (id_tarif, jenis_tarif, harga_per_malam, tgl_mulai, tgl_selesai, id_villa) FROM stdin;
TAR001	weekday	2500000.00	2026-01-01	2026-11-30	V001
TAR002	weekend	3500000.00	2026-01-01	2026-11-30	V001
TAR003	weekday	3000000.00	2026-12-01	2026-12-31	V001
TAR004	weekend	4000000.00	2026-12-01	2026-12-31	V001
TAR005	high season	5000000.00	2026-12-20	2026-12-31	V001
\.


--
-- TOC entry 3869 (class 0 OID 16845)
-- Dependencies: 217
-- Data for Name: villa; Type: TABLE DATA; Schema: public; Owner: aqila
--

COPY public.villa (id_villa, nama_villa, alamat, kapasitas_dasar, kapasitas_maks, status_villa) FROM stdin;
V001	Villa Shan	Megamendung, Kabupaten Bogor, Jawa Barat	1	35	tersedia
\.


--
-- TOC entry 3648 (class 2606 OID 16883)
-- Name: aturan_diskon aturan_diskon_pkey; Type: CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.aturan_diskon
    ADD CONSTRAINT aturan_diskon_pkey PRIMARY KEY (id_diskon);


--
-- TOC entry 3668 (class 2606 OID 16964)
-- Name: broker broker_pkey; Type: CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.broker
    ADD CONSTRAINT broker_pkey PRIMARY KEY (id_pengguna);


--
-- TOC entry 3650 (class 2606 OID 16891)
-- Name: denda_kapasitas denda_kapasitas_pkey; Type: CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.denda_kapasitas
    ADD CONSTRAINT denda_kapasitas_pkey PRIMARY KEY (id_denda);


--
-- TOC entry 3682 (class 2606 OID 17075)
-- Name: deposit deposit_pkey; Type: CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.deposit
    ADD CONSTRAINT deposit_pkey PRIMARY KEY (id_reservasi, no_deposit);


--
-- TOC entry 3672 (class 2606 OID 17002)
-- Name: detail_fasilitas detail_fasilitas_pkey; Type: CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.detail_fasilitas
    ADD CONSTRAINT detail_fasilitas_pkey PRIMARY KEY (id_reservasi, no_urut);


--
-- TOC entry 3674 (class 2606 OID 17019)
-- Name: detail_layanan detail_layanan_pkey; Type: CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.detail_layanan
    ADD CONSTRAINT detail_layanan_pkey PRIMARY KEY (id_reservasi, no_urut);


--
-- TOC entry 3678 (class 2606 OID 17047)
-- Name: diskon_reservasi diskon_reservasi_pkey; Type: CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.diskon_reservasi
    ADD CONSTRAINT diskon_reservasi_pkey PRIMARY KEY (id_reservasi, id_diskon);


--
-- TOC entry 3644 (class 2606 OID 16859)
-- Name: fasilitas fasilitas_pkey; Type: CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.fasilitas
    ADD CONSTRAINT fasilitas_pkey PRIMARY KEY (id_fasilitas);


--
-- TOC entry 3688 (class 2606 OID 17115)
-- Name: kategori_pengeluaran kategori_pengeluaran_pkey; Type: CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.kategori_pengeluaran
    ADD CONSTRAINT kategori_pengeluaran_pkey PRIMARY KEY (id_kategori);


--
-- TOC entry 3686 (class 2606 OID 17100)
-- Name: kerusakan kerusakan_pkey; Type: CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.kerusakan
    ADD CONSTRAINT kerusakan_pkey PRIMARY KEY (id_kerusakan);


--
-- TOC entry 3684 (class 2606 OID 17087)
-- Name: komisi_broker komisi_broker_pkey; Type: CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.komisi_broker
    ADD CONSTRAINT komisi_broker_pkey PRIMARY KEY (id_reservasi);


--
-- TOC entry 3692 (class 2606 OID 17144)
-- Name: kompensasi_double_booking kompensasi_double_booking_pkey; Type: CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.kompensasi_double_booking
    ADD CONSTRAINT kompensasi_double_booking_pkey PRIMARY KEY (id_kompensasi);


--
-- TOC entry 3652 (class 2606 OID 16902)
-- Name: layanan_tambahan layanan_tambahan_pkey; Type: CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.layanan_tambahan
    ADD CONSTRAINT layanan_tambahan_pkey PRIMARY KEY (id_layanan);


--
-- TOC entry 3694 (class 2606 OID 17154)
-- Name: log_perubahan log_perubahan_pkey; Type: CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.log_perubahan
    ADD CONSTRAINT log_perubahan_pkey PRIMARY KEY (id_log);


--
-- TOC entry 3680 (class 2606 OID 17063)
-- Name: pembayaran pembayaran_pkey; Type: CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.pembayaran
    ADD CONSTRAINT pembayaran_pkey PRIMARY KEY (id_reservasi, no_pembayaran);


--
-- TOC entry 3664 (class 2606 OID 16943)
-- Name: pemilik pemilik_pkey; Type: CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.pemilik
    ADD CONSTRAINT pemilik_pkey PRIMARY KEY (id_pengguna);


--
-- TOC entry 3690 (class 2606 OID 17123)
-- Name: pengeluaran pengeluaran_pkey; Type: CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.pengeluaran
    ADD CONSTRAINT pengeluaran_pkey PRIMARY KEY (id_pengeluaran);


--
-- TOC entry 3660 (class 2606 OID 16936)
-- Name: pengguna pengguna_pkey; Type: CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.pengguna
    ADD CONSTRAINT pengguna_pkey PRIMARY KEY (id_pengguna);


--
-- TOC entry 3662 (class 2606 OID 16938)
-- Name: pengguna pengguna_username_key; Type: CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.pengguna
    ADD CONSTRAINT pengguna_username_key UNIQUE (username);


--
-- TOC entry 3676 (class 2606 OID 17036)
-- Name: perpanjangan_inap perpanjangan_inap_pkey; Type: CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.perpanjangan_inap
    ADD CONSTRAINT perpanjangan_inap_pkey PRIMARY KEY (id_reservasi, no_urut);


--
-- TOC entry 3670 (class 2606 OID 16980)
-- Name: reservasi reservasi_pkey; Type: CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.reservasi
    ADD CONSTRAINT reservasi_pkey PRIMARY KEY (id_reservasi);


--
-- TOC entry 3666 (class 2606 OID 16953)
-- Name: staf staf_pkey; Type: CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.staf
    ADD CONSTRAINT staf_pkey PRIMARY KEY (id_pengguna);


--
-- TOC entry 3658 (class 2606 OID 16924)
-- Name: tamu_broker tamu_broker_pkey; Type: CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.tamu_broker
    ADD CONSTRAINT tamu_broker_pkey PRIMARY KEY (id_tamu);


--
-- TOC entry 3656 (class 2606 OID 16914)
-- Name: tamu_langsung tamu_langsung_pkey; Type: CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.tamu_langsung
    ADD CONSTRAINT tamu_langsung_pkey PRIMARY KEY (id_tamu);


--
-- TOC entry 3654 (class 2606 OID 16909)
-- Name: tamu tamu_pkey; Type: CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.tamu
    ADD CONSTRAINT tamu_pkey PRIMARY KEY (id_tamu);


--
-- TOC entry 3646 (class 2606 OID 16870)
-- Name: tarif tarif_pkey; Type: CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.tarif
    ADD CONSTRAINT tarif_pkey PRIMARY KEY (id_tarif);


--
-- TOC entry 3642 (class 2606 OID 16853)
-- Name: villa villa_pkey; Type: CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.villa
    ADD CONSTRAINT villa_pkey PRIMARY KEY (id_villa);


--
-- TOC entry 3703 (class 2606 OID 16965)
-- Name: broker broker_id_pengguna_fkey; Type: FK CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.broker
    ADD CONSTRAINT broker_id_pengguna_fkey FOREIGN KEY (id_pengguna) REFERENCES public.pengguna(id_pengguna) ON DELETE CASCADE;


--
-- TOC entry 3697 (class 2606 OID 16892)
-- Name: denda_kapasitas denda_kapasitas_id_villa_fkey; Type: FK CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.denda_kapasitas
    ADD CONSTRAINT denda_kapasitas_id_villa_fkey FOREIGN KEY (id_villa) REFERENCES public.villa(id_villa) ON DELETE CASCADE;


--
-- TOC entry 3715 (class 2606 OID 17076)
-- Name: deposit deposit_id_reservasi_fkey; Type: FK CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.deposit
    ADD CONSTRAINT deposit_id_reservasi_fkey FOREIGN KEY (id_reservasi) REFERENCES public.reservasi(id_reservasi) ON DELETE CASCADE;


--
-- TOC entry 3707 (class 2606 OID 17008)
-- Name: detail_fasilitas detail_fasilitas_id_fasilitas_fkey; Type: FK CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.detail_fasilitas
    ADD CONSTRAINT detail_fasilitas_id_fasilitas_fkey FOREIGN KEY (id_fasilitas) REFERENCES public.fasilitas(id_fasilitas);


--
-- TOC entry 3708 (class 2606 OID 17003)
-- Name: detail_fasilitas detail_fasilitas_id_reservasi_fkey; Type: FK CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.detail_fasilitas
    ADD CONSTRAINT detail_fasilitas_id_reservasi_fkey FOREIGN KEY (id_reservasi) REFERENCES public.reservasi(id_reservasi) ON DELETE CASCADE;


--
-- TOC entry 3709 (class 2606 OID 17025)
-- Name: detail_layanan detail_layanan_id_layanan_fkey; Type: FK CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.detail_layanan
    ADD CONSTRAINT detail_layanan_id_layanan_fkey FOREIGN KEY (id_layanan) REFERENCES public.layanan_tambahan(id_layanan);


--
-- TOC entry 3710 (class 2606 OID 17020)
-- Name: detail_layanan detail_layanan_id_reservasi_fkey; Type: FK CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.detail_layanan
    ADD CONSTRAINT detail_layanan_id_reservasi_fkey FOREIGN KEY (id_reservasi) REFERENCES public.reservasi(id_reservasi) ON DELETE CASCADE;


--
-- TOC entry 3712 (class 2606 OID 17053)
-- Name: diskon_reservasi diskon_reservasi_id_diskon_fkey; Type: FK CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.diskon_reservasi
    ADD CONSTRAINT diskon_reservasi_id_diskon_fkey FOREIGN KEY (id_diskon) REFERENCES public.aturan_diskon(id_diskon);


--
-- TOC entry 3713 (class 2606 OID 17048)
-- Name: diskon_reservasi diskon_reservasi_id_reservasi_fkey; Type: FK CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.diskon_reservasi
    ADD CONSTRAINT diskon_reservasi_id_reservasi_fkey FOREIGN KEY (id_reservasi) REFERENCES public.reservasi(id_reservasi) ON DELETE CASCADE;


--
-- TOC entry 3695 (class 2606 OID 16860)
-- Name: fasilitas fasilitas_id_villa_fkey; Type: FK CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.fasilitas
    ADD CONSTRAINT fasilitas_id_villa_fkey FOREIGN KEY (id_villa) REFERENCES public.villa(id_villa) ON DELETE CASCADE;


--
-- TOC entry 3699 (class 2606 OID 16970)
-- Name: tamu_broker fk_tamu_broker; Type: FK CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.tamu_broker
    ADD CONSTRAINT fk_tamu_broker FOREIGN KEY (id_broker) REFERENCES public.broker(id_pengguna) ON DELETE CASCADE;


--
-- TOC entry 3717 (class 2606 OID 17106)
-- Name: kerusakan kerusakan_id_reservasi_fkey; Type: FK CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.kerusakan
    ADD CONSTRAINT kerusakan_id_reservasi_fkey FOREIGN KEY (id_reservasi) REFERENCES public.reservasi(id_reservasi);


--
-- TOC entry 3718 (class 2606 OID 17101)
-- Name: kerusakan kerusakan_id_villa_fkey; Type: FK CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.kerusakan
    ADD CONSTRAINT kerusakan_id_villa_fkey FOREIGN KEY (id_villa) REFERENCES public.villa(id_villa);


--
-- TOC entry 3716 (class 2606 OID 17088)
-- Name: komisi_broker komisi_broker_id_reservasi_fkey; Type: FK CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.komisi_broker
    ADD CONSTRAINT komisi_broker_id_reservasi_fkey FOREIGN KEY (id_reservasi) REFERENCES public.reservasi(id_reservasi) ON DELETE CASCADE;


--
-- TOC entry 3722 (class 2606 OID 17145)
-- Name: kompensasi_double_booking kompensasi_double_booking_id_reservasi_fkey; Type: FK CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.kompensasi_double_booking
    ADD CONSTRAINT kompensasi_double_booking_id_reservasi_fkey FOREIGN KEY (id_reservasi) REFERENCES public.reservasi(id_reservasi) ON DELETE CASCADE;


--
-- TOC entry 3723 (class 2606 OID 17155)
-- Name: log_perubahan log_perubahan_id_pengguna_fkey; Type: FK CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.log_perubahan
    ADD CONSTRAINT log_perubahan_id_pengguna_fkey FOREIGN KEY (id_pengguna) REFERENCES public.pengguna(id_pengguna);


--
-- TOC entry 3714 (class 2606 OID 17064)
-- Name: pembayaran pembayaran_id_reservasi_fkey; Type: FK CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.pembayaran
    ADD CONSTRAINT pembayaran_id_reservasi_fkey FOREIGN KEY (id_reservasi) REFERENCES public.reservasi(id_reservasi) ON DELETE CASCADE;


--
-- TOC entry 3701 (class 2606 OID 16944)
-- Name: pemilik pemilik_id_pengguna_fkey; Type: FK CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.pemilik
    ADD CONSTRAINT pemilik_id_pengguna_fkey FOREIGN KEY (id_pengguna) REFERENCES public.pengguna(id_pengguna) ON DELETE CASCADE;


--
-- TOC entry 3719 (class 2606 OID 17124)
-- Name: pengeluaran pengeluaran_id_kategori_fkey; Type: FK CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.pengeluaran
    ADD CONSTRAINT pengeluaran_id_kategori_fkey FOREIGN KEY (id_kategori) REFERENCES public.kategori_pengeluaran(id_kategori);


--
-- TOC entry 3720 (class 2606 OID 17134)
-- Name: pengeluaran pengeluaran_id_kerusakan_fkey; Type: FK CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.pengeluaran
    ADD CONSTRAINT pengeluaran_id_kerusakan_fkey FOREIGN KEY (id_kerusakan) REFERENCES public.kerusakan(id_kerusakan);


--
-- TOC entry 3721 (class 2606 OID 17129)
-- Name: pengeluaran pengeluaran_id_villa_fkey; Type: FK CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.pengeluaran
    ADD CONSTRAINT pengeluaran_id_villa_fkey FOREIGN KEY (id_villa) REFERENCES public.villa(id_villa);


--
-- TOC entry 3711 (class 2606 OID 17037)
-- Name: perpanjangan_inap perpanjangan_inap_id_reservasi_fkey; Type: FK CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.perpanjangan_inap
    ADD CONSTRAINT perpanjangan_inap_id_reservasi_fkey FOREIGN KEY (id_reservasi) REFERENCES public.reservasi(id_reservasi) ON DELETE CASCADE;


--
-- TOC entry 3704 (class 2606 OID 16991)
-- Name: reservasi reservasi_id_pengguna_fkey; Type: FK CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.reservasi
    ADD CONSTRAINT reservasi_id_pengguna_fkey FOREIGN KEY (id_pengguna) REFERENCES public.pengguna(id_pengguna);


--
-- TOC entry 3705 (class 2606 OID 16986)
-- Name: reservasi reservasi_id_tamu_fkey; Type: FK CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.reservasi
    ADD CONSTRAINT reservasi_id_tamu_fkey FOREIGN KEY (id_tamu) REFERENCES public.tamu(id_tamu);


--
-- TOC entry 3706 (class 2606 OID 16981)
-- Name: reservasi reservasi_id_villa_fkey; Type: FK CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.reservasi
    ADD CONSTRAINT reservasi_id_villa_fkey FOREIGN KEY (id_villa) REFERENCES public.villa(id_villa);


--
-- TOC entry 3702 (class 2606 OID 16954)
-- Name: staf staf_id_pengguna_fkey; Type: FK CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.staf
    ADD CONSTRAINT staf_id_pengguna_fkey FOREIGN KEY (id_pengguna) REFERENCES public.pengguna(id_pengguna) ON DELETE CASCADE;


--
-- TOC entry 3700 (class 2606 OID 16925)
-- Name: tamu_broker tamu_broker_id_tamu_fkey; Type: FK CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.tamu_broker
    ADD CONSTRAINT tamu_broker_id_tamu_fkey FOREIGN KEY (id_tamu) REFERENCES public.tamu(id_tamu) ON DELETE CASCADE;


--
-- TOC entry 3698 (class 2606 OID 16915)
-- Name: tamu_langsung tamu_langsung_id_tamu_fkey; Type: FK CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.tamu_langsung
    ADD CONSTRAINT tamu_langsung_id_tamu_fkey FOREIGN KEY (id_tamu) REFERENCES public.tamu(id_tamu) ON DELETE CASCADE;


--
-- TOC entry 3696 (class 2606 OID 16871)
-- Name: tarif tarif_id_villa_fkey; Type: FK CONSTRAINT; Schema: public; Owner: aqila
--

ALTER TABLE ONLY public.tarif
    ADD CONSTRAINT tarif_id_villa_fkey FOREIGN KEY (id_villa) REFERENCES public.villa(id_villa) ON DELETE CASCADE;


-- Completed on 2026-12-01 12:14:53 WIB

--
-- PostgreSQL database dump complete
--

\unrestrict AzwomFN6tMLfKpixg4uHeGw2XRGYpwfeUZxghjGvkW3VJblHq0G98BsxGugWs7F

